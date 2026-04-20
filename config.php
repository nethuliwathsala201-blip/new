<?php
// ============================================================
// SocialBoost Pro — config.php
// Database connection & global system variables
// ============================================================

define('DB_HOST',     'localhost');
define('DB_USER',     'root');
define('DB_PASS',     '');
define('DB_NAME',     'socialboost_pro');
define('DB_CHARSET',  'utf8mb4');

// ── Site Identity ─────────────────────────────────────────
define('SITE_NAME',   'SocialBoost Pro');
define('SITE_URL',    'https://yourdomain.com');   // change in production
define('CURRENCY',    'LKR');

// ── Points Scaling ────────────────────────────────────────
define('PTS_EASY',    5);
define('PTS_MEDIUM',  10);
define('PTS_HARD',    20);

// Promotion cost (50% margin over earn value)
define('PROMO_EASY',   10);
define('PROMO_MEDIUM', 20);
define('PROMO_HARD',   40);

// ── Referral Commission ───────────────────────────────────
define('REFERRAL_PCT', 10);   // 10% of withdrawal/promotion value

// ── Minimum Withdrawal (LKR) ──────────────────────────────
define('MIN_WITHDRAW', 500);

// ── Points to LKR Rate ────────────────────────────────────
define('PTS_TO_LKR',   2);    // 1 pt = Rs. 2

// ── Leaderboard Daily Reward Range ───────────────────────
define('LEADER_MIN',   300);
define('LEADER_MAX',   500);

// ── Upload Directory ──────────────────────────────────────
define('UPLOAD_DIR',  __DIR__ . '/uploads/');
define('UPLOAD_URL',  SITE_URL . '/uploads/');

// ── Session Lifetime (seconds) ───────────────────────────
define('SESSION_TTL', 86400);   // 24 h

// ── Anti-cache version stamp ─────────────────────────────
define('V', time());

// ─────────────────────────────────────────────────────────
// Database Connection (PDO)
// ─────────────────────────────────────────────────────────
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(503);
    die(json_encode(['error' => 'Database unavailable. Please try again later.']));
}

// ─────────────────────────────────────────────────────────
// Session Bootstrap
// ─────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_TTL,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ─────────────────────────────────────────────────────────
// Helper Functions
// ─────────────────────────────────────────────────────────

/** Redirect with optional flash message */
function redirect(string $url, string $msg = '', string $type = 'info'): void {
    if ($msg) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
    }
    header("Location: $url");
    exit;
}

/** Escape HTML output */
function e(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Generate unique referral code */
function genReferralCode(): string {
    return strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
}

/** Require user login */
function requireLogin(): array {
    if (empty($_SESSION['user_id'])) {
        redirect('/auth.php?next=' . urlencode($_SERVER['REQUEST_URI']));
    }
    return $_SESSION['user'] ?? [];
}

/** Notify a user */
function notify(PDO $pdo, int $userId, string $title, string $message): void {
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
    $stmt->execute([$userId, $title, $message]);
}

/** Flash message renderer (call inside HTML) */
function renderFlash(): void {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $colors = [
            'success' => 'from-emerald-500/20 to-emerald-600/10 border-emerald-500/30 text-emerald-300',
            'error'   => 'from-red-500/20 to-red-600/10 border-red-500/30 text-red-300',
            'info'    => 'from-blue-500/20 to-blue-600/10 border-blue-500/30 text-blue-300',
            'warning' => 'from-amber-500/20 to-amber-600/10 border-amber-500/30 text-amber-300',
        ];
        $cls = $colors[$f['type']] ?? $colors['info'];
        echo '<div class="flash-msg bg-gradient-to-r ' . $cls . ' border rounded-xl px-4 py-3 mb-4 text-sm animate-fade-in">'
           . e($f['msg']) . '</div>';
    }
}
