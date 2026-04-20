# ⚡ SocialBoost Pro — v2.0

**Sri Lanka's #1 Social Exchange Platform**
Built with PHP 8+, MySQL, Tailwind CSS — Glassmorphism Dark UI

---

## 📁 File Structure

```
socialboost_pro/
├── config.php          ← DB connection + global constants + helpers
├── auth.php            ← User register/login (phone number only)
├── dashboard.php       ← Main UI + Profile + Notifications + Referrals sub-pages
├── chat.php            ← AJAX community chat (3s polling)
├── wallet.php          ← Buy points (slip upload) + Withdraw LKR
├── promote.php         ← Create & complete social boost tasks
├── logout.php          ← User logout
├── schema.sql          ← Full MySQL database schema + default admin
├── .htaccess           ← Apache security + anti-cache headers
├── uploads/            ← Payment slip uploads (auto-created)
└── admin/
    ├── _guard.php      ← Admin auth guard (include in all admin pages)
    ├── login.php       ← Isolated admin login
    ├── logout.php      ← Admin logout
    ├── index.php       ← God-Mode admin dashboard (Chart.js stats)
    └── manage.php      ← Users · Deposits · Withdrawals · Tasks · Chat · Leaderboard
```

---

## 🚀 Installation

### 1. Database Setup
```bash
mysql -u root -p < schema.sql
```
Or import `schema.sql` via phpMyAdmin.

### 2. Configure `config.php`
```php
define('DB_HOST',   'localhost');
define('DB_USER',   'your_db_user');
define('DB_PASS',   'your_db_password');
define('DB_NAME',   'socialboost_pro');
define('SITE_URL',  'https://yourdomain.com');
```

### 3. Upload Files
Upload all files to your web root (e.g., `public_html/`).

Create writable uploads directory:
```bash
mkdir uploads && chmod 755 uploads
```

### 4. Admin Login
- **URL:** `yourdomain.com/admin/login.php`
- **Username:** `admin`
- **Password:** `Nikeshala@20051109`

> ⚠ **IMPORTANT:** Change the admin password immediately after first login:
> ```bash
> php -r "echo password_hash('YourNewPassword', PASSWORD_BCRYPT, ['cost'=>12]);"
> ```
> Then run in MySQL:
> ```sql
> UPDATE admins SET password='$2y$12$...' WHERE username='admin';
> ```

---

## 💰 Business Logic

| Hardness | Earn (doer) | Cost (promoter) | Margin |
|----------|------------|-----------------|--------|
| Easy     | 5 pts      | 10 pts/unit     | 50%    |
| Medium   | 10 pts     | 20 pts/unit     | 50%    |
| Hard     | 20 pts     | 40 pts/unit     | 50%    |

**Points → LKR:** 1 Pt = Rs. 2  
**Referral commission:** 10% (auto-credited when referral withdraws or promotes)  
**Daily leaderboard reward:** Rs. 300–500 (admin-controlled, manual)  
**Minimum withdrawal:** Rs. 500

---

## 🔧 Admin Panel Features

| Section | Functions |
|---------|-----------|
| Dashboard | Platform stats, charts, quick actions, recent activity |
| Users | Approve/ban users, adjust points/LKR balance |
| Deposits | View payment slips, approve/reject with user notification |
| Withdrawals | Process requests, mark paid or reject (auto-refund) |
| Tasks | Change task status (active/paused/completed/rejected), delete |
| Chat | View and delete messages from the community chat |
| Leaderboard | View daily top earners, award Rs.300–500 rewards |

---

## 👤 User Features

| Page | Features |
|------|---------|
| Dashboard | Stats, leaderboard, recent transactions, referral code |
| Boost/Tasks | Filter by platform, do tasks, create campaigns |
| Wallet | Buy points (slip upload), withdraw LKR, transaction history |
| Chat | Real-time community chat (AJAX 3s polling) |
| Notifications | System notifications with read/unread state |
| Referrals | Referral stats, referred users list, share code |
| Profile | Update name, change password, account info |

---

## 📱 Median.co / WebView APK Optimization

Anti-cache meta tags on every page:
```html
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
```

All CSS/JS assets use dynamic versioning:
```php
src="script.js?v=<?= time() ?>"
```

Apache headers via `.htaccess` also enforce no-cache for all PHP files.

---

## 📢 Ad Network Integration

Replace placeholder divs with actual ad codes:

**Adsterra Banner:**
```html
<!-- In dashboard.php, replace "ADVERTISEMENT SLOT (728×90)" -->
<script async src="//your-adsterra-tag.com/..."></script>
```

**Monetag Video:**
```html
<!-- In dashboard.php, replace "VIDEO AD SLOT" -->
<script src="//monetag-script.com/..."></script>
```

**Sidebar Ad (Adsterra 160×300):**
```html
<!-- In dashboard.php sidebar, replace "AD SLOT" -->
<script>...</script>
```

---

## 🔒 Security Features

- ✅ Admin login completely separate from user auth
- ✅ PHP sessions with `httponly`, `samesite=Lax` cookies
- ✅ File uploads restricted to images/PDF only
- ✅ `.htaccess` blocks direct access to config/SQL/env files
- ✅ All DB queries use PDO prepared statements (SQL injection protected)
- ✅ Passwords hashed with `PASSWORD_BCRYPT` cost 12
- ✅ Admin brute-force protection (1s delay on failed login)
- ✅ XSS protection via `htmlspecialchars()` on all output

---

## ⚙️ PHP Requirements

- PHP 8.0+
- PDO MySQL extension (`extension=pdo_mysql`)
- `file_uploads = On`
- `upload_max_filesize = 5M` (or more)
- `post_max_size = 6M`
- Apache with `mod_rewrite` + `mod_headers` enabled

---

## 📊 Database Tables

| Table | Purpose |
|-------|---------|
| `users` | User accounts with points & LKR balance |
| `admins` | Admin accounts (separate from users) |
| `tasks` | Social boost tasks created by users |
| `task_completions` | Completed tasks per user |
| `transactions` | All financial/points transactions |
| `promotions` | Boost campaigns created by users |
| `withdrawals` | Withdrawal requests |
| `referral_commissions` | Referral commission log |
| `chat_messages` | Community chat messages |
| `leaderboard_rewards` | Daily top earner rewards issued |
| `notifications` | In-app notifications per user |
