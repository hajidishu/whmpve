# WHMPVE

[简体中文](README.md)

WHMPVE is an open-source WHMCS module for selling and automatically provisioning LXC containers and KVM virtual machines on Proxmox VE.

I started WHMPVE to build a free, full-featured integration between WHMCS and Proxmox VE. The options I found were incomplete open-source projects and paid modules such as the one from ModulesGarden.

> Try the module in action or support its development by purchasing a VPS from [Hajimao IDC](https://hajimao.top/index.php?rp=/store/ca-lite-ovh).

## Installation and usage

- [Illustrated deployment guide (Chinese)](docs/install.md)
- [LXC and KVM image downloads](https://github.com/hajidishu/whmpve/tree/main/templates)
- [Interface languages and adding translations (Chinese)](docs/languages.md)

Use the WHMPVE administration page to connect Proxmox VE servers and configure the module.

### Web console relay

The web console relay runs as a standalone Python script. Keep `console_gateway.py` running in the background. The guides use systemd to manage the process.

- [Deploy the Python web console relay (Chinese)](docs/console-python.md)
- [Serve the Python relay over TLS with Nginx (Chinese)](docs/console-nginx.md)
- [Serve the Python relay over TLS with Apache2 (Chinese)](docs/console-apache2.md)

If your Proxmox VE server uses its built-in certificates, configure WHMPVE to trust the root CA certificate at `/etc/pve/pve-root-ca.pem`. The web console needs the root CA to verify the node certificate.

## License

This project is licensed under the [GNU General Public License v3.0 (GPL-3.0)](https://www.gnu.org/licenses/gpl-3.0.html).
