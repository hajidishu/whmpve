# WHMPVE

[English](readme_en.md)

WHMPVE是一个开源的whmcs对接pve自动化售卖lxc容器和kvm虚拟机的方案

之所以要开发WHMPVE是因为我发现竟然都2026年了，仍然没有一个免费且功能完善的whmcs对接pve方案，在以前你要么使用开源的半成品方案，要么付费使用模块花园的商业解决方案

>如果你想看一下本模块具体效果或者是想支持作者的开发，可以在哈基猫idc购买一台小鸡：https://hajimao.top/index.php?rp=/store/ca-lite-ovh

## 安装与使用

- [插件完整部署教程（含配图）](docs/install.md)
- [LXC 和 KVM 镜像下载](https://github.com/hajidishu/whmpve/tree/main/templates)
- [界面语言与新增翻译](docs/languages.md)

注：某些功能在本模块管理页面和whmcs原生页面都有提供（例如服务器对接），但是请务必在插件页面使用这些功能，因为whmcs原生提供的这些功能并不完整，我们并不想把功能拆散到一大堆页面中

### 网页控制台中继（任选一种）

>由于php是世界上最好的语言，所以无法使用php来做网页控制台中继，所以我们提供了一个简易的python单文件实现
>你可以在下方了解如何使用，简而言之你只需要确保这个python文件一直在后台运行就行了，示例指南使用systemd服务，你也可以使用其他方式

- [Python 网页控制台中继部署指南](docs/console-python.md)
- [使用Nginx为python控制台中继提供tls](docs/console-nginx.md)
- [使用Apache2为python控制台中继提供tls](docs/console-apache2.md)

注：如果你pve使用自签证书，请确保whmcs里面填写的是根证书而不是节点证书，填写节点证书你会遇到全部vps功能都正常，但是控制台报错的问题，这个问题来自php和python在处理证书上面的差异

pve的根证书在 /etc/pve/pve-root-ca.pem ，请确保你使用的是这个证书，而不是/nodes下面的

## 许可证

本项目采用 [GNU General Public License v3.0（GPL-3.0）](https://www.gnu.org/licenses/gpl-3.0.html)。
