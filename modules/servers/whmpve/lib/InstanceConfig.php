<?php
declare(strict_types=1);
namespace Whmpve;

use WHMCS\Database\Capsule as DB;

final class InstanceConfig
{
    public static function sync(array $instance,array $spec,array $config,bool $syncRate): array
    {
        if (!$instance['applied'] || !empty($config['lock'])) { return $spec; }
        $next=$spec;
        $lxc=$instance['kind']==='lxc';
        $hostname=$config[$lxc ? 'hostname' : 'name'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,62}$/D',$hostname)) { $hostname=$instance['hostname']; }
        if (($config['sockets'] ?? 1)==1 && empty($config['vcpus']) && isset($config['cores'])
            && $config['cores']>=1 && $config['cores']<=128) {
            $next['cores']=(int)$config['cores'];
            $limit=(float)($config['cpulimit'] ?? 0);
            $next['cpu_limit']=$limit>0 ? min($limit,$next['cores']) : $next['cores'];
        }
        if (preg_match('/^(?:current=)?(\d+)(?:,|$)/',(string)($config['memory'] ?? ''),$memory)
            && $memory[1]>=32 && $memory[1]<=1048576) {
            $next['memory_mib']=(int)$memory[1];
        }
        if ($lxc && isset($config['swap']) && $config['swap']>=0 && $config['swap']<=1048576) {
            $next['swap_mib']=(int)$config['swap'];
        }
        if ($syncRate) {
            $rates=[];
            foreach ($config as $key=>$nic) {
                if (!preg_match('/^net\d+$/D',$key)) { continue; }
                if (!preg_match('/(?:^|,)rate=([^,]+)/',$nic,$match)) { $rates[]=0; }
                elseif (is_numeric($match[1])) { $rates[]=(float)$match[1]; }
                else { $rates=[]; break; }
            }
            // WHMPVE splits one aggregate limit equally across the NICs.
            if (count(array_unique($rates))===1) {
                $mbps=round(array_sum($rates)*8*1048576/1000000,3);
                if ($mbps<=100000 && ($mbps>0 || !$rates[0])) { $next['bandwidth_mbps']=$mbps; }
            }
        }
        $inventory=Util::unpack($instance['disks']);
        if ($inventory) {
            $vmid=(int)$instance['vmid'];
            Disks::ownedVolumes($instance,$config,$vmid);
            $indexes=array_flip(array_column($spec['data_disks'] ?? [],'id'));
            foreach ($inventory as $key=>$disk) {
                if ((int)$disk['vmid']!==$vmid) { return $spec; }
                $size=Disks::size(Pve::sizeGib($config[$disk['slot']]));
                if ($size<=$disk['size_gib']) { continue; }
                $inventory[$key]['size_gib']=$size;
                if (!$disk['id']) { $next['disk_gib']=max($size,$spec['disk_gib']); }
                elseif (isset($indexes[$disk['id']])) {
                    $index=$indexes[$disk['id']];
                    $next['data_disks'][$index]['size_gib']=max($size,$spec['data_disks'][$index]['size_gib']);
                }
            }
        }
        if ($next==$spec && $hostname===$instance['hostname']) { return $spec; }
        return DB::connection()->transaction(function() use($instance,$hostname,$spec,$next,$inventory) {
            $query=DB::table('mod_whmpve_instances')->where('id',$instance['id']);
            $current=(array)$query->lockForUpdate()->first();
            foreach (['server_id','service_id','uuid','vmid','lifecycle','hostname','applied','disks'] as $field) {
                if (($current[$field] ?? null)!==$instance[$field]) { return $spec; }
            }
            $tasks=DB::table('mod_whmpve_tasks')->where('service_id',$instance['service_id']);
            if ((clone $tasks)->whereIn('status',['queued','running'])->exists()) { return $spec; }
            // A failed write can still be retried with its original configuration revision.
            if ($current['last_error'] && $tasks->whereIn('action',['edit_config','addon_apply','change_package','traffic','traffic_reset'])
                ->orderByDesc('id')->value('status')==='failed') { return $spec; }
            $updates=['hostname'=>$hostname,'applied'=>Util::json($next),'updated_at'=>Util::now()];
            if ($inventory) { $updates['disks']=Util::json($inventory); }
            $query->update($updates);
            return $next;
        });
    }

    public static function editable(string $lifecycle,string $status,?string $reason): bool
    {
        return ($lifecycle==='active' && $status==='Active')
            || ($lifecycle==='suspended' && $status==='Suspended' && $reason===Traffic::REASON);
    }

    public static function revision(array $instance,array $addresses): string
    {
        sort($addresses,SORT_STRING);
        return hash('sha256',Util::json([$instance['vmid'],$instance['desired'],$instance['applied'],$addresses]));
    }

    public static function afterPackage(array $target,array $baseline,array $effective): array
    {
        foreach (['cores','memory_mib','swap_mib','disk_gib'] as $key) {
            $target[$key]+=max(0,$effective[$key]-($baseline[$key] ?? $effective[$key]));
        }
        $target['cores']=Util::integer($target['cores'],1,128,Lang::text('ui.cpu_cores'));
        $target['memory_mib']=Util::integer($target['memory_mib'],32,1048576,Lang::text('ui.memory_mib'));
        $target['swap_mib']=Util::integer($target['swap_mib'],0,1048576,'Swap（MiB）');
        $target['disk_gib']=Disks::size($target['disk_gib']);
        $oldDisks=array_column($baseline['data_disks'] ?? [],'size_gib','id');
        $effectiveDisks=array_column($effective['data_disks'] ?? [],'size_gib','id');
        foreach ($target['data_disks'] as &$disk) {
            $id=$disk['id'];
            $disk['size_gib']=Disks::size($disk['size_gib']+max(0,($effectiveDisks[$id] ?? 0)-($oldDisks[$id] ?? 0)));
        }
        unset($disk);
        foreach (['bandwidth_mbps','cpu_limit'] as $key) {
            if ($effective[$key]!=($baseline[$key] ?? $effective[$key])) { $target[$key]=$effective[$key]; }
        }
        if (($effective['traffic_gb'] ?? 0)!=($baseline['traffic_gb'] ?? 0)) {
            $target['traffic_gb']=$effective['traffic_gb'] ?? 0;
        }
        $target['cpu_limit']=min($target['cpu_limit'],$target['cores']);
        foreach (['ipv4_count','ipv6_count','ip_pool_ids','network'] as $key) {
            if (isset($effective[$key])) { $target[$key]=$effective[$key]; }
        }
        return $target;
    }

    public static function edit(array $input,array $spec): array
    {
        if (array_key_exists('traffic_gb',$input)) { $spec['traffic_gb']=Traffic::quota($input['traffic_gb']); }
        foreach (['cores'=>[1,128,Lang::text('ui.cpu_cores')],'memory_mib'=>[32,1048576,Lang::text('ui.memory_mib')]] as $key=>[$min,$max,$label]) {
            $spec[$key]=Util::integer($input[$key] ?? null,$min,$max,$label);
        }
        $rate=$input['bandwidth_mbps'] ?? null;
        if (!is_numeric($rate) || !is_finite((float)$rate) || $rate<0 || $rate>100000 || ($rate>0 && $rate<0.001)) {
            throw new Fault(Lang::text('message.range_required',['field'=>Lang::text('ui.bandwidth_mbps'),'min'=>0,'max'=>100000]));
        }
        $spec['bandwidth_mbps']=round((float)$rate,3);
        $limit=$input['cpu_limit'] ?? null;
        if (!is_numeric($limit) || !is_finite((float)$limit) || $limit<.1 || $limit>$spec['cores']) {
            throw Fault::localized('message.enter_a_cpu_limit_between_0_1');
        }
        $spec['cpu_limit']=(float)$limit;
        if ($spec['kind']==='lxc') { $spec['swap_mib']=Util::integer($input['swap_mib'] ?? null,0,1048576,'Swap（MiB）'); }
        $disk=Disks::size($input['disk_gib'] ?? null);
        if ($disk<$spec['disk_gib']) { throw Fault::localized('message.the_system_disk_can_only_be_expanded'); }
        $spec['disk_gib']=$disk;
        foreach ($spec['data_disks'] ?? [] as $i=>$disk) {
            $size=Disks::size($input['disk_size_'.$disk['id']] ?? null);
            if ($size<$disk['size_gib']) { throw new Fault(Lang::text('ui.data_disk').$disk['id'].Lang::text('message.can_only_be_expanded')); }
            $spec['data_disks'][$i]['size_gib']=$size;
        }
        $network=[];
        foreach (['bridge','vlan','mtu','dns','prefix4','prefix6','gateway4','gateway6'] as $key) {
            $value=$input[$key] ?? '';
            if (!is_string($value)) { throw Fault::localized('message.invalid_network_configuration_format'); }
            $value=trim($value);
            if ($value==='') { continue; }
            $network[$key]=match ($key) {
                'vlan'=>Util::integer($value,0,4094,'VLAN'),
                'mtu'=>Util::integer($value,576,9000,'MTU'),
                'prefix4'=>Util::integer($value,1,32,Lang::text('ui.ipv4_prefix_length')),
                'prefix6'=>Util::integer($value,1,128,Lang::text('ui.ipv6_prefix_length')),
                'gateway4','gateway6'=>$value==='-' ? '' : Ipam::address($value,(int)substr($key,-1)),
                'dns'=>self::dns($value),
                'bridge'=>preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D',$value) ? $value : throw Fault::localized('message.invalid_bridge_name'),
            };
        }
        $spec['network']=$network;
        return $spec;
    }

    private static function dns(string $value): string
    {
        if ($value==='-') { return ''; }
        $ips=preg_split('/[\s,，]+/',$value,-1,PREG_SPLIT_NO_EMPTY);
        foreach ($ips as $ip) { if (!filter_var($ip,FILTER_VALIDATE_IP)) { throw Fault::localized('message.enter_ip_addresses_for_dns_servers'); } }
        return implode(' ',array_unique($ips));
    }

    public static function addresses(mixed $input): array
    {
        if (!is_string($input) || strlen($input)>2048) { throw Fault::localized('message.invalid_ip_address_format'); }
        $addresses=[];
        $counts=[4=>0,6=>0];
        foreach (preg_split('/[\s,，]+/',trim($input),-1,PREG_SPLIT_NO_EMPTY) as $value) {
            $family=str_contains($value,':') ? 6 : 4;
            $address=Ipam::address($value,$family);
            if (isset($addresses[$address])) { throw new Fault(Lang::text('message.duplicate_ip_address').$address); }
            if (++$counts[$family]>16) { throw Fault::localized('message.enter_at_most_16_addresses_of_each'); }
            $addresses[$address]=true;
        }
        $result=array_keys($addresses);
        sort($result,SORT_STRING);
        return $result;
    }
}
