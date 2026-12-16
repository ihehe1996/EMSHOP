<div align="center">

# EMSHOP

**开源 PHP 电商 / CMS 系统 · 多商户 · 插件化 · 多币种**

[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Version](https://img.shields.io/badge/version-1.3.60-blue)](./init.php)
[![License](https://img.shields.io/badge/license-open%20source-green)](./license.txt)

简体中文 | [English](#english)

</div>

---

## 简体中文

> [!WARNING]
> 本项目当前处于开发阶段，尚未正式上线。`main` 分支暂为占位，请勿将 `develop` 分支的测试代码用于生产环境。稳定版本发布后会在 [Releases](../../releases) 提供下载。

### EMSHOP 是什么

EMSHOP 是一套基于 PHP 的开源电商 / 内容管理系统，面向**多商户、多商品类型、多币种**等场景。核心保持精简与可编排，商品类型、支付、上游对接等能力通过插件扩展，同时内置博客、页面、媒体等 CMS 基础模块。

### 功能概览

- 🏪 **多商户后台** —— 独立商品管理、订单处理、店铺余额与提现
- 🧩 **商品类型插件化** —— 虚拟卡密、实物商品等类型由插件注册，核心只负责编排
- 🔄 **订单状态机** —— `pending` / `paid` / `delivering` / `delivered` / `completed` / `refunding` / `refunded`
- ⚙️ **CLI 后台任务** —— 发货队列、心跳检测、订单轮询与商品同步（`php server start`）
- 💱 **多币种展示** —— 主货币记账 + 访客侧换算显示（符号 + 汇率快照）
- 🎟️ **营销体系** —— 优惠券、满减规则、返佣
- 🛍️ **应用商店** —— 插件上架与付费安装
- 📝 **CMS 模块** —— 博客 / 分类 / 标签 / 评论、自定义页面、媒体附件、导航、友情链接、多语言

### 📖 安装教程

图文详解（宝塔面板）：**[EMSHOP 安装教程 · 宝塔面板图文详解](https://blog.isspass.com/post/emshop-%E5%AE%89%E8%A3%85%E6%95%99%E7%A8%8B-%E5%AE%9D%E5%A1%94%E9%9D%A2%E6%9D%BF-%E5%9B%BE%E6%96%87%E8%AF%A6%E8%A7%A3)**

### 运行环境

| 组件 | 版本要求 |
| --- | --- |
| PHP | 7.4+（兼容 8.0，需 CLI） |
| MySQL / MariaDB | 5.7+ / 10.3+ |
| Web Server | Nginx / Apache（需 `mod_rewrite`） |
| 进程守护 | 宝塔 Supervisor / systemd（托管 `php server start`） |

### 快速开始

```bash
# 1. 克隆开发分支
git clone -b develop https://github.com/ihehe1996/EMSHOP.git
cd EMSHOP

# 2. 准备环境配置（可选）
cp .env.example .env   # 开发环境用，生产环境可直接跳过

# 3. 安装
# 访问 http://your-domain/install/ 跟随引导完成
# 安装向导会写入 config.php 并生成 install/install.lock

# 4. 启动后台任务服务（发货队列 / 定时任务）
php server start
```

详细步骤（含宝塔面板配置、伪静态、Supervisor 守护）请参考上方 [安装教程](https://blog.isspass.com/post/emshop-%E5%AE%89%E8%A3%85%E6%95%99%E7%A8%8B-%E5%AE%9D%E5%A1%94%E9%9D%A2%E6%9D%BF-%E5%9B%BE%E6%96%87%E8%AF%A6%E8%A7%A3)。

#### 配置说明

- 生产环境配置以 `config.php` 为准
- 开发环境可复制 `.env.example` 为 `.env` 覆盖应用与数据库配置，优先级：`系统环境变量 > .env > config.php`
- `.env` 含数据库密码，已被 `.gitignore` 忽略，请勿提交
- 后台入口路径可通过 `EM_APP_ADMIN_ENTRY` 自定义（默认 `/admin`）

#### CLI 常用命令

```bash
php server start     # 启动主进程与插件 worker
php server stop      # 停止
php server status    # 查看状态
php server reload    # 平滑重载
php server restart   # 重启
```

### 分支策略

| 分支 | 说明 |
| --- | --- |
| `main` | 稳定发布快照（当前暂未放代码） |
| `develop` | 开发主线，代码会频繁变动 |

贡献代码请基于 `develop` 切分支，PR 目标分支选 `develop`。

### 开源协议

见 [LICENSE](./license.txt)。核心代码无二次开发约束，第三方组件仍遵循其各自协议。

---

<a id="english"></a>

## English

> [!WARNING]
> This project is under active development and not yet officially released. The `main` branch is currently a placeholder — please do not use test code from the `develop` branch in production. Stable releases will be published under [Releases](../../releases).

### What is EMSHOP

EMSHOP is an open-source e-commerce / CMS system written in PHP, built for **multi-vendor, pluggable product types, and multi-currency** scenarios. The core stays lean and orchestration-only; product types, payments, upstream integrations and more are extended through plugins. It also ships with CMS essentials: blog, pages, media, navigation, and i18n.

### Features

- 🏪 **Multi-vendor dashboard** — independent product management, order handling, store balance and withdrawals
- 🧩 **Pluggable product types** — virtual card/key, physical goods, etc. are registered by plugins; the core only orchestrates
- 🔄 **Order state machine** — `pending` / `paid` / `delivering` / `delivered` / `completed` / `refunding` / `refunded`
- ⚙️ **CLI background workers** — delivery queue, heartbeat monitoring, order polling and product sync (`php server start`)
- 💱 **Multi-currency display** — bookkeeping in base currency + visitor-side converted display (symbol + exchange-rate snapshot)
- 🎟️ **Marketing tools** — coupons, spend-threshold discounts, commissions
- 🛍️ **App Store** — plugin listing and paid installation
- 📝 **CMS modules** — blog / categories / tags / comments, custom pages, media attachments, navigation, friend links, multi-language

### 📖 Installation Guide

Illustrated walkthrough (Baota Panel): **[EMSHOP Installation Guide · Baota Panel Step-by-Step](https://blog.isspass.com/post/emshop-%E5%AE%89%E8%A3%85%E6%95%99%E7%A8%8B-%E5%AE%9D%E5%A1%94%E9%9D%A2%E6%9D%BF-%E5%9B%BE%E6%96%87%E8%AF%A6%E8%A7%A3)**

### Requirements

| Component | Version |
| --- | --- |
| PHP | 7.4+ (8.0 compatible; CLI required) |
| MySQL / MariaDB | 5.7+ / 10.3+ |
| Web Server | Nginx / Apache (with `mod_rewrite`) |
| Process Manager | Baota Supervisor / systemd (to run `php server start`) |

### Quick Start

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

#### Configuration

- Production configuration lives in `config.php`
- For development, copy `.env.example` to `.env` to override app and database settings. Priority: `system env vars > .env > config.php`
- `.env` contains database credentials and is git-ignored — never commit it
- The admin entry path can be customized via `EM_APP_ADMIN_ENTRY` (default `/admin`)

#### CLI Commands

```bash
php server start     # start the master process and plugin workers
php server stop      # stop
php server status    # show status
php server reload    # graceful reload
php server restart   # restart
```

### Branching Strategy

| Branch | Purpose |
| --- | --- |
| `main` | Stable release snapshots (no code yet) |
| `develop` | Active development mainline, changes frequently |

Base your feature branches on `develop` and target PRs at `develop`.

### License

See [LICENSE](./license.txt). The core source code has no restrictions on modification or commercial use; third-party components remain under their own licenses.
