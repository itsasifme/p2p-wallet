<div align="center">

# p2p-wallet

Peer-to-peer wallet built with Laravel and Vue 3, with currency conversion, transaction history and stats.

[![Tests](https://github.com/itsasifme/p2p-wallet/actions/workflows/tests.yml/badge.svg)](https://github.com/itsasifme/p2p-wallet/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
![Laravel](https://img.shields.io/badge/Laravel-9-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.0-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Sanctum](https://img.shields.io/badge/Sanctum-3-FF2D20?logo=laravel&logoColor=white)

</div>

---

A simple **peer-to-peer (P2P) wallet system** built with **Laravel 9 (backend)** and **Vue 3 (frontend)**.  
It provides user authentication, wallet statistics, transaction management, and money transfer between USD and EUR wallets with live currency conversion, via a RESTful API with **Sanctum token-based authentication**.

---

## 🚀 Features

- **User Authentication:** Registration, login, and logout using Sanctum tokens. 🔑  
- **Wallet Statistics:** Balance, total sent and received, top sender and more. 📊  
- **Transactions:** View all transactions, sent money, and received money. 💸  
- **Send Money:** Two steps (initiate, then confirm), with a live conversion rate. 🔄  
- **Safe Transfers:** No double spending, exact money in cents, and safe retries. See [Consistency & concurrency](#-consistency--concurrency). 🔒  
- **Frontend:** Single-page application built with **Vue 3**, Vue Router, and dynamic components. 🎨  
- **Queue Processing:** "Money received" emails are sent by a queued job. ⚡  
- **Postman Collection:** Ready-to-use API collection for testing endpoints. 📬  

---

## 🔒 Consistency & concurrency

A wallet must never let the same money be spent twice. Three things make sure of that.

**1. The balance is checked again, under a lock, when a transfer is confirmed.**  
Sending money has two steps: `initiate-send-money` creates a transfer and shows the rate, then `complete-send-money` confirms it. The balance only counts *successful* transfers, so a check at initiate alone is not enough: a user could initiate two 600 USD transfers from a 1000 USD wallet and confirm both.

So confirming a transfer runs inside one database transaction:

1. Lock the sender's row (`SELECT ... FOR UPDATE`). Any other confirmation for the same sender now waits.
2. Read the transfer again under a lock, so it can't be confirmed twice.
3. Work out the balance and compare. Not enough money: the transfer is marked `failed`.
4. Mark it `success` and commit. The lock is released, and the next waiting request sees the new balance.

The "money received" email is sent only after the commit.

**2. Money is stored as whole cents.**  
`10.50` is stored as the integer `1050`. Integers add up exactly; floats don't (`0.1 + 0.2` is `0.30000000000000004`). Amounts are turned into cents from the request *string*, so no float is ever used. The only rounding is once, when the conversion rate is applied. The API still shows amounts as strings like `"10.50"`.

**3. Retries are safe with an `Idempotency-Key`.**  
The client sends an `Idempotency-Key` header with each new transfer (the Vue app sends a random UUID). If the same request comes again, for example after a timeout or a double click, the API returns the first transfer instead of creating a new one. A unique index on `(sender_id, idempotency_key)` also covers two retries that arrive at exactly the same time. Reusing a key for a different amount or receiver returns `409 Conflict`.

```mermaid
sequenceDiagram
    autonumber
    participant A as Request A (600 USD)
    participant B as Request B (600 USD)
    participant API as Laravel API
    participant DB as Database

    Note over A,B: Balance is 1000 USD. Both transfers were initiated.
    A->>API: PUT complete-send-money/1
    B->>API: PUT complete-send-money/2
    API->>DB: BEGIN, lock sender row (for A)
    API->>DB: BEGIN, lock sender row (for B)
    Note over DB: B waits until A commits
    API->>DB: A: balance 1000 >= 600, status = success
    API->>DB: COMMIT (A)
    API-->>A: 200 Transaction successful
    API->>DB: B gets the lock: balance 400 < 600, status = failed
    API->>DB: COMMIT (B)
    API-->>B: 400 Insufficient balance
```

These rules are covered by tests in `tests/Feature/DoubleSpendTest.php`, `IdempotencyTest.php` and `WalletBalanceTest.php`.

---

## 📂 Backend API Routes (Laravel)

All API routes are prefixed with `/v1`.

### 🔓 Public Routes

| Method | Path | Description |
| :---: | :--- | :--- |
| `POST` | `/v1/registration` | Register a new user. 📝 |
| `POST` | `/v1/login` | Login and receive a Sanctum token. 🔑 |

### 🔒 Protected Routes (`auth:sanctum`)

| Method | Path | Description |
| :---: | :--- | :--- |
| `GET` | `/v1/statistics` | View wallet statistics. 📊 |
| `GET` | `/v1/transactions` | View all transactions. 💼 |
| `GET` | `/v1/sent-money-transactions` | View sent money transactions. ➡️ |
| `GET` | `/v1/received-money-transactions` | View received money transactions. ⬅️ |
| `POST` | `/v1/initiate-send-money` | Initiate a money transfer. Send an `Idempotency-Key` header to make retries safe. 💸 |
| `PUT` | `/v1/complete-send-money/{transaction}` | Confirm (`success`) or cancel (`cancel`) a transfer. Only the sender can do this. 🔒 |
| `GET` | `/v1/logout` | Logout and revoke the token. 🚪 |

---

## 📂 Frontend Routes (Vue 3)

Uses **Vue Router** with `createWebHistory` and dynamic components.

| Path | Name | Description | Component |
| :---: | :--- | :--- | :--- |
| `/` | `home` | Homepage | `Home.vue` |
| `/signup` | `signup` | Signup form | `Signup.vue` |
| `/login` | `login` | Login form | `Login.vue` |
| `/dashboard` | `dashboard` | Main dashboard | `Dashboard.vue` |
| `/dashboard/statistics` | `dashboard.statistics` | Wallet statistics | `Statistics.vue` |
| `/dashboard/transactions` | `dashboard.transactions` | Transaction list | `Transactions.vue` |

- Dashboard routes are **nested**, with a default redirect to `dashboard.statistics`.  
- Meta titles are dynamically updated per route.  

---

## 🛠️ Installation Instructions

Needs PHP 8.1, Composer, Node.js and MySQL.

```bash
git clone https://github.com/itsasifme/p2p-wallet.git
cd p2p-wallet
./setup.sh
```

The script installs the packages, builds the front end, creates `.env` and sets up the database. The first run stops so you can set the database login in `.env`. Run it again after that. On Windows, run it from Git Bash.

Or do it by hand:

### 1️⃣ Clone Repository

```bash
git clone https://github.com/itsasifme/p2p-wallet.git
cd p2p-wallet
```

### 2️⃣ Install Dependencies

```bash
composer install
npm install
```

### 3️⃣ Environment Setup

```bash
cp .env.example .env
php artisan key:generate
```

* Configure database and email (SMTP) settings.
* Set `CURRENCY_API_KEY` to your [apilayer Currency Data API](https://apilayer.com/marketplace/currency_data-api) key.

### 4️⃣ Database Setup

```bash
php artisan migrate:fresh --seed
```

This creates 4 demo users (2 USD, 2 EUR). Each starts with a balance of 1000.00.

### 5️⃣ Run Backend & Frontend

Backend (Laravel):

```bash
php artisan serve
```

Frontend (Vue 3):

```bash
npm run dev
```

Browse at [http://localhost:8000/](http://localhost:8000/)

### 6️⃣ Queue Worker

```bash
php artisan queue:work
```

### 7️⃣ Run Tests

```bash
php artisan test
```

Tests use an in-memory SQLite database and a fake currency API, so they need no MySQL and no API key.

---

## 📬 Postman API Collection

* [P2P Wallet API Collection](https://asifs-team.postman.co/workspace/My-Workspace~f1158975-2e9e-4979-8c40-9bdf2695c4c2/collection/22819528-bd816e34-3a0f-4622-a7c3-854ee26177a1?action=share&creator=22819528)
* Or find `p2p-wallet.postman_collection.json` in the project root.

---

## 👍 Notes

* Ensure **queues** are running for transaction processing.
* Set correct **SMTP** settings to enable email notifications.
* Protected routes require **Sanctum token** in `Authorization: Bearer {token}` header.
* Vue 3 frontend interacts with backend APIs via the defined routes.

---

Made with ❤️ using **Laravel 9** & **Vue 3**.
