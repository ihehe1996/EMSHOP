<div align="center">

# EMSHOP

**Open-source PHP e-commerce / CMS · Multi-vendor · Pluggable · Multi-currency**

[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Version](https://img.shields.io/badge/version-1.3.60-blue)](./init.php)
[![License](https://img.shields.io/badge/license-open%20source-green)](./license.txt)

[简体中文](./README.md) | English

</div>

---

> [!WARNING]
> This project is under active development and not yet officially released. The `main` branch is currently a placeholder — please do not use test code from the `develop` branch in production. Stable releases will be published under [Releases](../../releases).

## What is EMSHOP

EMSHOP is an open-source e-commerce / CMS system written in PHP, built for **multi-vendor, pluggable product types, and multi-currency** scenarios. The core stays lean and orchestration-only; product types, payments, upstream integrations and more are extended through plugins. It also ships with CMS essentials: blog, pages, media, navigation, and i18n.

## Features

- 🏪 **Multi-vendor dashboard** — independent product management, order handling, store balance and withdrawals
- 🧩 **Pluggable product types** — virtual card/key, physical goods, etc. are registered by plugins; the core only orchestrates
- 🔄 **Order state machine** — `pending` / `paid` / `delivering` / `delivered` / `completed` / `refunding` / `refunded`
- ⚙️ **CLI background workers** — delivery queue, heartbeat monitoring, order polling and product sync (`php server start`)
- 💱 **Multi-currency display** — bookkeeping in base currency + visitor-side converted display (symbol + exchange-rate snapshot)
- 🎟️ **Marketing tools** — coupons, spend-threshold discounts, commissions
- 🛍️ **App Store** — plugin listing and paid installation
- 📝 **CMS modules** — blog / categories / tags / comments, custom pages, media attachments, navigation, friend links, multi-language

## 📖 Installation Guide

Illustrated walkthrough (Baota Panel): **[EMSHOP Installation Guide · Baota Panel Step-by-Step](https://blog.isspass.com/post/emshop-%E5%AE%89%E8%A3%85%E6%95%99%E7%A8%8B-%E5%AE%9D%E5%A1%94%E9%9D%A2%E6%9D%BF-%E5%9B%BE%E6%96%87%E8%AF%A6%E8%A7%A3)**

## Requirements

| Component | Version |
| --- | --- |
| PHP | 7.4+ (8.0 compatible; CLI required) |
| MySQL / MariaDB | 5.7+ / 10.3+ |
| Web Server | Nginx / Apache (with `mod_rewrite`) |
| Process Manager | Baota Supervisor / systemd (to run `php server start`) |

## Quick Start

```bash
# 1. Clone the develop branch
git clone -b develop https://github.com/ihehe1996/EMSHOP.git
cd EMSHOP

# 2. Prepare environment config (optional)
cp .env.example .env   # for development; skip in production

# 3. Install
# Open http://your-domain/install/ and follow the wizard
# It writes config.php and creates install/install.lock

# 4. Start background workers (delivery queue / scheduled tasks)
php server start
```

For full instructions (Baota Panel setup, URL rewrite rules, Supervisor daemon), see the [Installation Guide](https://blog.isspass.com/post/emshop-%E5%AE%89%E8%A3%85%E6%95%99%E7%A8%8B-%E5%AE%9D%E5%A1%94%E9%9D%A2%E6%9D%BF-%E5%9B%BE%E6%96%87%E8%AF%A6%E8%A7%A3) above.

### Configuration

- Production configuration lives in `config.php`
- For development, copy `.env.example` to `.env` to override app and database settings. Priority: `system env vars > .env > config.php`
- `.env` contains database credentials and is git-ignored — never commit it
- The admin entry path can be customized via `EM_APP_ADMIN_ENTRY` (default `/admin`)

### CLI Commands

```bash
php server start     # start the master process and plugin workers
php server stop      # stop
php server status    # show status
php server reload    # graceful reload
php server restart   # restart
```

## Branching Strategy

| Branch | Purpose |
| --- | --- |
| `main` | Stable release snapshots (no code yet) |
| `develop` | Active development mainline, changes frequently |

Base your feature branches on `develop` and target PRs at `develop`.

## License

See [LICENSE](./license.txt). The core source code has no restrictions on modification or commercial use; third-party components remain under their own licenses.
