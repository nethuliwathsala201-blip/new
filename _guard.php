<?php
// ============================================================
// admin/_guard.php — Admin authentication guard
// Include at top of every admin page
// ============================================================
require_once __DIR__ . '/../config.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Refresh admin row
$adminStmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
$adminStmt->execute([$_SESSION['admin_id']]);
$adminUser = $adminStmt->fetch();
if (!$adminUser) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// ── Admin helpers ─────────────────────────────────────────
function adminNav(string $active = ''): void {
    $links = [
        'index'   => ['🏠', 'Dashboard', 'index.php'],
        'users'   => ['👥', 'Users',     'manage.php?s=users'],
        'slips'   => ['💳', 'Deposits',  'manage.php?s=slips'],
        'withd'   => ['💸', 'Withdrawals','manage.php?s=withdrawals'],
        'tasks'   => ['🎮', 'Tasks',     'manage.php?s=tasks'],
        'chat'    => ['💬', 'Chat Mod',  'manage.php?s=chat'],
        'leaders' => ['🏆', 'Leaderboard','manage.php?s=leaderboard'],
    ];
    foreach ($links as $key => [$icon, $label, $href]) {
        $cls = $active === $key ? 'nav-item active' : 'nav-item';
        echo "<a href='$href' class='$cls'><span class='icon'>$icon</span>$label</a>";
    }
}
