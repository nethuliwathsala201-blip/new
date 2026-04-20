<?php
// ============================================================
// SocialBoost Pro — dashboard.php
// Main user interface + Profile + Notifications sub-pages
// ============================================================
require_once __DIR__ . '/config.php';
$user = requireLogin();
$uid  = (int)$_SESSION['user_id'];

// Refresh user row
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$uid]);
$user = $stmt->fetch();
$_SESSION['user'] = $user;

$page = $_GET['page'] ?? 'home';

// ── Handle Profile Update ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($page === 'profile' || isset($_POST['update_profile']))) {
    $name = trim($_POST['full_name'] ?? $user['full_name']);
    if ($name && strlen($name) >= 2) {
        $pdo->prepare("UPDATE users SET full_name=? WHERE id=?")->execute([$name, $uid]);
        // Handle password change
        if (!empty($_POST['new_password']) && strlen($_POST['new_password']) >= 6) {
            if (password_verify($_POST['current_password'] ?? '', $user['password'])) {
                $hash = password_hash($_POST['new_password'], PASSWORD_BCRYPT, ['cost' => 12]);
                $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $uid]);
                redirect('/dashboard.php?page=profile', '✅ Password updated.', 'success');
            } else {
                redirect('/dashboard.php?page=profile', '❌ Current password incorrect.', 'error');
            }
        }
        redirect('/dashboard.php?page=profile', '✅ Profile updated.', 'success');
    }
}

// ── Mark notifications as read ────────────────────────────
if ($page === 'notifications') {
    $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$uid]);
}

// ── Stats ─────────────────────────────────────────────────
$tc = $pdo->prepare("SELECT COUNT(*) FROM task_completions WHERE user_id=? AND status='approved'");
$tc->execute([$uid]); $totalDone = $tc->fetchColumn();

$av = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE status='active' AND owner_id != ?");
$av->execute([$uid]); $avail = $av->fetchColumn();

$pw = $pdo->prepare("SELECT COUNT(*) FROM withdrawals WHERE user_id=? AND status='pending'");
$pw->execute([$uid]); $pendingWithdraw = $pw->fetchColumn();

$rc = $pdo->prepare("SELECT COUNT(*) FROM users WHERE referred_by=?");
$rc->execute([$uid]); $refCount = $rc->fetchColumn();

$notif = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0");
$notif->execute([$uid]); $unread = $notif->fetchColumn();

$ptsVal = $user['points'] * PTS_TO_LKR;

// ── Home page data ─────────────────────────────────────────
if ($page === 'home') {
    $leaders = $pdo->query("
        SELECT u.full_name, COUNT(tc.id) as done
        FROM task_completions tc
        JOIN users u ON u.id = tc.user_id
        WHERE DATE(tc.completed_at) = CURDATE() AND tc.status = 'approved'
        GROUP BY tc.user_id ORDER BY done DESC LIMIT 5
    ")->fetchAll();

    $txns = $pdo->prepare("SELECT * FROM transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 8");
    $txns->execute([$uid]); $recentTxns = $txns->fetchAll();

    $tasks = $pdo->prepare("
        SELECT t.*, u.full_name as poster
        FROM tasks t JOIN users u ON u.id=t.owner_id
        WHERE t.status='active' AND t.owner_id != ?
        ORDER BY t.created_at DESC LIMIT 6
    ");
    $tasks->execute([$uid]); $taskList = $tasks->fetchAll();
}

// ── Notifications page data ────────────────────────────────
if ($page === 'notifications') {
    $notifs = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50");
    $notifs->execute([$uid]); $notifList = $notifs->fetchAll();
}

// ── Referral page data ─────────────────────────────────────
if ($page === 'referral') {
    $refs = $pdo->prepare("SELECT full_name, status, created_at FROM users WHERE referred_by=? ORDER BY created_at DESC");
    $refs->execute([$uid]); $refList = $refs->fetchAll();
    $refEarnings = $pdo->prepare("SELECT SUM(commission_lkr) FROM referral_commissions WHERE referrer_id=?");
    $refEarnings->execute([$uid]); $totalRefEarnings = $refEarnings->fetchColumn() ?? 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<title><?= $page === 'home' ? 'Dashboard' : ucfirst($page) ?> — <?= SITE_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{
  --bg:#060b17;--sidebar-bg:rgba(255,255,255,.03);--glass:rgba(255,255,255,.04);
  --border:rgba(255,255,255,.07);--accent:#6c63ff;--accent2:#00d4ff;
  --text:#e2e8f0;--muted:#64748b;--success:#10b981;--warn:#f59e0b;--danger:#ef4444;
}
*{box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;overflow-x:hidden;}
::-webkit-scrollbar{width:4px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:var(--accent);border-radius:2px}
.layout{display:flex;min-height:100vh;}
.sidebar{width:260px;flex-shrink:0;background:var(--sidebar-bg);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;height:100vh;z-index:100;transition:transform .3s ease;}
.main{margin-left:260px;flex:1;padding:2rem;min-height:100vh;}
@media(max-width:768px){
  .sidebar{transform:translateX(-100%);}.sidebar.open{transform:translateX(0);}
  .main{margin-left:0;padding:1rem;padding-bottom:80px;}
  .bottom-nav{display:flex!important;}
}
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:rgba(6,11,23,.97);backdrop-filter:blur(24px);border-top:1px solid var(--border);z-index:200;padding:.5rem 0;}
.logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.35rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;padding:1.5rem 1.25rem .5rem;}
.nav-section{padding:.5rem .75rem;font-size:.7rem;font-weight:600;text-transform:uppercase;letter-spacing:1.5px;color:var(--muted);}
.nav-item{display:flex;align-items:center;gap:.75rem;padding:.7rem 1.25rem;border-radius:12px;margin:.1rem .5rem;color:#94a3b8;text-decoration:none;font-size:.875rem;font-weight:500;transition:all .2s;}
.nav-item:hover,.nav-item.active{background:rgba(108,99,255,.12);color:var(--accent);}
.nav-item .icon{font-size:1.1rem;width:20px;text-align:center;}
.nav-badge{margin-left:auto;background:var(--accent);color:#fff;font-size:.7rem;padding:.1rem .45rem;border-radius:999px;font-weight:700;}
.card{background:var(--glass);border:1px solid var(--border);border-radius:18px;padding:1.5rem;backdrop-filter:blur(12px);}
.card-sm{padding:1rem 1.25rem;}
.stat-card{background:var(--glass);border:1px solid var(--border);border-radius:18px;padding:1.25rem;position:relative;overflow:hidden;transition:transform .2s,box-shadow .2s;}
.stat-card:hover{transform:translateY(-3px);box-shadow:0 8px 32px rgba(108,99,255,.15);}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:18px 18px 0 0;}
.stat-num{font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;line-height:1;}
.stat-label{font-size:.75rem;color:var(--muted);margin-top:.25rem;font-weight:500;}
.task-card{background:var(--glass);border:1px solid var(--border);border-radius:14px;padding:1rem 1.25rem;display:flex;align-items:center;gap:1rem;transition:all .2s;}
.task-card:hover{border-color:var(--accent);background:rgba(108,99,255,.06);}
.platform-badge{padding:.2rem .55rem;border-radius:6px;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;}
.pts-badge{font-family:'Syne',sans-serif;font-weight:700;font-size:.9rem;}
.prog-bar{height:4px;background:rgba(255,255,255,.07);border-radius:4px;overflow:hidden;}
.prog-fill{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:4px;}
.ldr-row{display:flex;align-items:center;gap:.75rem;padding:.6rem 0;border-bottom:1px solid var(--border);}
.ldr-row:last-child{border-bottom:none;}
.fade-up{animation:fadeUp .5s ease both;}
@keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
.stagger-1{animation-delay:.05s}.stagger-2{animation-delay:.1s}.stagger-3{animation-delay:.15s}.stagger-4{animation-delay:.2s}
.orb{position:fixed;border-radius:50%;filter:blur(90px);pointer-events:none;z-index:0;}
.orb1{width:500px;height:500px;background:radial-gradient(circle,rgba(108,99,255,.08),transparent 70%);top:-150px;right:-100px;}
.orb2{width:400px;height:400px;background:radial-gradient(circle,rgba(0,212,255,.06),transparent 70%);bottom:-100px;left:-100px;}
.avatar{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:.9rem;flex-shrink:0;}
/* Profile & Notif */
.inp{width:100%;background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:12px;padding:.75rem 1rem;color:var(--text);font-size:.9rem;outline:none;transition:border .2s;}
.inp:focus{border-color:var(--accent);}
label{font-size:.8rem;color:var(--muted);display:block;margin-bottom:.35rem;font-weight:500;}
.btn-primary{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border:none;padding:.75rem 2rem;border-radius:12px;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;transition:all .2s;}
.btn-primary:hover{opacity:.9;transform:translateY(-1px);}
.notif-item{background:var(--glass);border:1px solid var(--border);border-radius:14px;padding:1rem 1.25rem;display:flex;gap:.75rem;align-items:flex-start;transition:border-color .2s;}
.notif-item.unread{border-color:rgba(108,99,255,.3);background:rgba(108,99,255,.06);}
.notif-dot{width:8px;height:8px;border-radius:50%;background:var(--accent);flex-shrink:0;margin-top:.35rem;}
/* Sidebar overlay bg on mobile */
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99;}
.sidebar-overlay.show{display:block;}
</style>
</head>
<body>
<div class="orb orb1"></div>
<div class="orb orb2"></div>

<!-- Sidebar Overlay (mobile) -->
<div class="sidebar-overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- ── Sidebar ─────────────────────────────────────────── -->
<aside class="sidebar" id="sidebar">
  <div class="logo">⚡ <?= SITE_NAME ?></div>

  <!-- User Info -->
  <div class="flex items-center gap-3 px-5 py-3 mb-2">
    <div class="avatar" style="width:40px;height:40px;font-size:1rem;"><?= strtoupper(substr($user['full_name'],0,1)) ?></div>
    <div>
      <div class="text-sm font-semibold"><?= e(explode(' ',$user['full_name'])[0]) ?></div>
      <div class="text-xs text-slate-500"><?= e($user['phone']) ?></div>
    </div>
  </div>

  <nav class="flex-1 overflow-y-auto">
    <div class="nav-section">Main</div>
    <a href="dashboard.php"        class="nav-item <?= $page==='home'?'active':'' ?>"><span class="icon">🏠</span>Dashboard</a>
    <a href="promote.php"          class="nav-item"><span class="icon">🚀</span>Boost / Tasks</a>
    <a href="wallet.php"           class="nav-item"><span class="icon">💰</span>Wallet
      <?php if($pendingWithdraw): ?><span class="nav-badge"><?= $pendingWithdraw ?></span><?php endif; ?>
    </a>
    <a href="chat.php"             class="nav-item"><span class="icon">💬</span>Community Chat</a>

    <div class="nav-section">Account</div>
    <a href="dashboard.php?page=notifications" class="nav-item <?= $page==='notifications'?'active':'' ?>">
      <span class="icon">🔔</span>Notifications
      <?php if($unread): ?><span class="nav-badge"><?= $unread ?></span><?php endif; ?>
    </a>
    <a href="dashboard.php?page=referral" class="nav-item <?= $page==='referral'?'active':'' ?>"><span class="icon">👥</span>Referrals</a>
    <a href="dashboard.php?page=profile"  class="nav-item <?= $page==='profile'?'active':'' ?>"><span class="icon">⚙️</span>Profile</a>
    <a href="logout.php"                  class="nav-item" style="color:#f87171;"><span class="icon">🚪</span>Logout</a>
  </nav>

  <!-- Ad Slot Sidebar -->
  <div class="p-3">
    <div style="min-height:80px;background:rgba(255,255,255,.03);border:1px dashed rgba(255,255,255,.08);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.7rem;color:var(--muted)">
      <!-- Adsterra 160x300 -->
      AD SLOT
    </div>
  </div>
</aside>

<!-- ── Main Content ────────────────────────────────────── -->
<main class="main" style="position:relative;z-index:1">
  <!-- Mobile Header -->
  <div class="flex items-center justify-between mb-5 md:hidden">
    <div style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.2rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;">⚡ <?= SITE_NAME ?></div>
    <button onclick="openSidebar()" style="background:var(--glass);border:1px solid var(--border);border-radius:10px;padding:.45rem .7rem;color:var(--text);cursor:pointer;font-size:1.1rem;">☰</button>
  </div>

  <?php renderFlash(); ?>

  <!-- ════════════════════════════════════════════════════ -->
  <!-- HOME PAGE                                           -->
  <!-- ════════════════════════════════════════════════════ -->
  <?php if ($page === 'home'): ?>

  <!-- Stats Row -->
  <div class="grid grid-cols-2 gap-3 mb-6 lg:grid-cols-4">
    <div class="stat-card fade-up stagger-1">
      <div class="text-2xl mb-1">⭐</div>
      <div class="stat-num text-indigo-400"><?= number_format($user['points'],1) ?></div>
      <div class="stat-label">Points Balance</div>
      <div class="text-xs text-slate-500 mt-1">≈ Rs.<?= number_format($ptsVal,2) ?></div>
    </div>
    <div class="stat-card fade-up stagger-2">
      <div class="text-2xl mb-1">💵</div>
      <div class="stat-num text-emerald-400">Rs.<?= number_format($user['balance_lkr'],2) ?></div>
      <div class="stat-label">Cash Balance</div>
    </div>
    <div class="stat-card fade-up stagger-3">
      <div class="text-2xl mb-1">✅</div>
      <div class="stat-num text-cyan-400"><?= $totalDone ?></div>
      <div class="stat-label">Tasks Done</div>
    </div>
    <div class="stat-card fade-up stagger-4">
      <div class="text-2xl mb-1">👥</div>
      <div class="stat-num text-amber-400"><?= $refCount ?></div>
      <div class="stat-label">Referrals</div>
    </div>
  </div>

  <!-- Referral Banner -->
  <div class="card mb-6 fade-up" style="background:linear-gradient(135deg,rgba(108,99,255,.15),rgba(0,212,255,.08));border-color:rgba(108,99,255,.3);">
    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
      <div class="flex-1">
        <div class="font-semibold text-sm mb-1">🎯 Your Referral Code</div>
        <div class="text-xs text-slate-400">Earn <strong>10% commission</strong> every time your referral withdraws or promotes!</div>
      </div>
      <div class="flex items-center gap-2">
        <code style="background:rgba(0,0,0,.3);border:1px solid var(--border);padding:.4rem .9rem;border-radius:10px;font-size:1rem;font-weight:700;letter-spacing:2px;color:var(--accent2);"><?= e($user['referral_code']) ?></code>
        <button onclick="navigator.clipboard.writeText('<?= e($user['referral_code']) ?>');this.textContent='✅';setTimeout(()=>this.textContent='Copy',2000)" style="background:var(--accent);color:#fff;border:none;border-radius:10px;padding:.4rem .75rem;cursor:pointer;font-size:.8rem;font-weight:600;">Copy</button>
      </div>
    </div>
  </div>

  <!-- Ad Banner -->
  <div style="min-height:90px;background:var(--glass);border:1px dashed rgba(255,255,255,.07);border-radius:14px;display:flex;align-items:center;justify-content:center;color:var(--muted);font-size:.75rem;margin-bottom:1.5rem;">
    <!-- Adsterra 728x90 / Monetag Banner -->
    ADVERTISEMENT SLOT (728×90)
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Available Tasks -->
    <div class="lg:col-span-2 fade-up">
      <div class="flex items-center justify-between mb-3">
        <h2 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1.05rem;">🎮 Available Tasks <span class="text-sm text-slate-500 font-normal">(<?= $avail ?> total)</span></h2>
        <a href="promote.php" style="font-size:.8rem;color:var(--accent);text-decoration:none;font-weight:600;">View All →</a>
      </div>
      <div class="flex flex-col gap-3">
        <?php if (!$taskList): ?>
          <div class="card card-sm text-slate-400 text-sm text-center py-4">No tasks available right now. Check back soon!</div>
        <?php endif; ?>
        <?php foreach ($taskList as $t):
          $ptColors  = ['easy'=>'#10b981','medium'=>'#f59e0b','hard'=>'#ef4444'];
          $platColors = ['youtube'=>'#ff2222','instagram'=>'#e1306c','tiktok'=>'#69c9d0','facebook'=>'#1877f2','twitter'=>'#1da1f2','other'=>'#6c63ff'];
          $ptClr  = $ptColors[$t['hardness']] ?? '#6c63ff';
          $plClr  = $platColors[$t['platform']] ?? '#6c63ff';
          $pct    = $t['target_count'] ? min(100, round($t['done_count']/$t['target_count']*100)) : 0;
        ?>
        <div class="task-card">
          <span class="platform-badge" style="background:<?= $plClr ?>22;color:<?= $plClr ?>;"><?= e($t['platform']) ?></span>
          <div class="flex-1 min-w-0">
            <div class="text-sm font-semibold truncate mb-1"><?= e($t['title']) ?></div>
            <div class="prog-bar"><div class="prog-fill" style="width:<?= $pct ?>%"></div></div>
            <div class="text-xs text-slate-500 mt-1"><?= $t['done_count'] ?>/<?= $t['target_count'] ?> done</div>
          </div>
          <div class="text-right flex-shrink-0">
            <div class="pts-badge" style="color:<?= $ptClr ?>">+<?= $t['points_reward'] ?> Pts</div>
            <div class="text-xs text-slate-500 capitalize"><?= $t['hardness'] ?></div>
          </div>
          <a href="promote.php?do=<?= $t['id'] ?>" style="background:var(--accent);color:#fff;border:none;padding:.35rem .75rem;border-radius:8px;font-size:.8rem;font-weight:600;text-decoration:none;flex-shrink:0;">Do ➜</a>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Sidebar Column -->
    <div class="flex flex-col gap-5">
      <!-- Leaderboard -->
      <div class="card fade-up">
        <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:.75rem;">🏆 Today's Leaderboard</div>
        <?php if (!$leaders): ?>
          <div class="text-slate-500 text-xs text-center py-3">No activity today yet</div>
        <?php endif; ?>
        <?php foreach ($leaders as $i => $l):
          $medals = ['🥇','🥈','🥉','4️⃣','5️⃣'];
        ?>
        <div class="ldr-row">
          <span style="font-family:'Syne',sans-serif;font-weight:800;font-size:1rem;width:28px;text-align:center;"><?= $medals[$i] ?? ($i+1) ?></span>
          <div class="avatar" style="width:28px;height:28px;font-size:.75rem;"><?= strtoupper(substr($l['full_name'],0,1)) ?></div>
          <div class="flex-1 text-sm truncate"><?= e(explode(' ',$l['full_name'])[0]) ?></div>
          <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.85rem;color:var(--accent2);"><?= $l['done'] ?> tasks</div>
        </div>
        <?php endforeach; ?>
        <div class="text-xs text-slate-500 mt-3 text-center">🎁 Top earner wins <strong>Rs.300–500</strong> daily!</div>
      </div>

      <!-- Recent Transactions -->
      <div class="card fade-up">
        <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:.75rem;">📋 Recent Transactions</div>
        <?php if (!$recentTxns): ?>
          <div class="text-slate-500 text-xs text-center py-3">No transactions yet</div>
        <?php endif; ?>
        <?php foreach ($recentTxns as $tx):
          $isPos = in_array($tx['type'],['deposit','earn','referral_commission','reward']);
          $clr   = $tx['status']==='pending' ? 'var(--warn)' : ($isPos ? 'var(--success)' : 'var(--danger)');
          $sign  = $isPos ? '+' : '-';
          $unit  = $tx['currency']==='points' ? ' Pts' : ' LKR';
        ?>
        <div class="flex items-center gap-2 py-2 border-b border-white/5 last:border-0">
          <div class="flex-1 min-w-0">
            <div class="text-xs font-medium truncate capitalize"><?= e(str_replace('_',' ',$tx['type'])) ?></div>
            <div class="text-xs text-slate-500"><?= date('d M, H:i', strtotime($tx['created_at'])) ?></div>
          </div>
          <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.85rem;color:<?= $clr ?>;">
            <?= $sign ?><?= number_format(abs($tx['amount']),1) ?><?= $unit ?>
          </div>
        </div>
        <?php endforeach; ?>
        <a href="wallet.php" style="display:block;text-align:center;margin-top:.75rem;font-size:.8rem;color:var(--accent);text-decoration:none;font-weight:600;">View All →</a>
      </div>

      <!-- Video Ad Slot -->
      <div style="min-height:120px;background:var(--glass);border:1px dashed rgba(255,255,255,.07);border-radius:14px;display:flex;align-items:center;justify-content:center;color:var(--muted);font-size:.75rem;">
        <!-- Monetag / Adsterra Video Ad -->
        VIDEO AD SLOT
      </div>
    </div>
  </div>

  <!-- ════════════════════════════════════════════════════ -->
  <!-- NOTIFICATIONS PAGE                                  -->
  <!-- ════════════════════════════════════════════════════ -->
  <?php elseif ($page === 'notifications'): ?>
  <div style="max-width:700px;">
    <h1 style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;margin-bottom:1.5rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;">🔔 Notifications</h1>
    <?php if (!$notifList): ?>
      <div class="card text-center text-slate-400 py-8">No notifications yet. You're all caught up!</div>
    <?php endif; ?>
    <div class="flex flex-col gap-3">
    <?php foreach ($notifList as $n): ?>
    <div class="notif-item <?= $n['is_read'] ? '' : 'unread' ?>">
      <?php if (!$n['is_read']): ?><div class="notif-dot"></div><?php endif; ?>
      <div class="flex-1">
        <div style="font-weight:600;font-size:.9rem;margin-bottom:.2rem;"><?= e($n['title']) ?></div>
        <div style="font-size:.83rem;color:#94a3b8;"><?= e($n['message']) ?></div>
        <div style="font-size:.7rem;color:var(--muted);margin-top:.35rem;"><?= date('d M Y, H:i', strtotime($n['created_at'])) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
  </div>

  <!-- ════════════════════════════════════════════════════ -->
  <!-- REFERRALS PAGE                                      -->
  <!-- ════════════════════════════════════════════════════ -->
  <?php elseif ($page === 'referral'): ?>
  <div style="max-width:750px;">
    <h1 style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;margin-bottom:1.5rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;">👥 Referral Program</h1>

    <!-- Stats -->
    <div class="grid grid-cols-3 gap-3 mb-6">
      <div class="stat-card">
        <div class="text-xl mb-1">👥</div>
        <div class="stat-num text-indigo-400"><?= $refCount ?></div>
        <div class="stat-label">Total Referrals</div>
      </div>
      <div class="stat-card">
        <div class="text-xl mb-1">💰</div>
        <div class="stat-num text-emerald-400">Rs.<?= number_format($totalRefEarnings,2) ?></div>
        <div class="stat-label">Total Earned</div>
      </div>
      <div class="stat-card">
        <div class="text-xl mb-1">📊</div>
        <div class="stat-num text-cyan-400"><?= REFERRAL_PCT ?>%</div>
        <div class="stat-label">Commission Rate</div>
      </div>
    </div>

    <!-- Referral Code -->
    <div class="card mb-5" style="background:linear-gradient(135deg,rgba(108,99,255,.15),rgba(0,212,255,.08));border-color:rgba(108,99,255,.3);">
      <div class="font-semibold mb-2">🎯 Share Your Referral Code</div>
      <div class="text-xs text-slate-400 mb-3">Earn <?= REFERRAL_PCT ?>% of their withdrawal or promotion amount — credited automatically!</div>
      <div class="flex items-center gap-3 flex-wrap">
        <code style="background:rgba(0,0,0,.4);border:1px solid var(--border);padding:.5rem 1.25rem;border-radius:12px;font-size:1.1rem;font-weight:800;letter-spacing:3px;color:var(--accent2);"><?= e($user['referral_code']) ?></code>
        <button onclick="navigator.clipboard.writeText('<?= e($user['referral_code']) ?>');this.textContent='✅ Copied!';setTimeout(()=>this.textContent='📋 Copy Code',2000)" style="background:var(--accent);color:#fff;border:none;border-radius:10px;padding:.5rem 1rem;cursor:pointer;font-size:.85rem;font-weight:700;">📋 Copy Code</button>
        <button onclick="navigator.share({title:'Join SocialBoost Pro',text:'Use my code <?= e($user['referral_code']) ?> to sign up!',url:'<?= SITE_URL ?>/auth.php?mode=register&ref=<?= e($user['referral_code']) ?>'})" style="background:rgba(16,185,129,.15);color:#34d399;border:1px solid rgba(16,185,129,.3);border-radius:10px;padding:.5rem 1rem;cursor:pointer;font-size:.85rem;font-weight:700;">📤 Share</button>
      </div>
    </div>

    <!-- Referral List -->
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:.85rem;">Your Referred Users</div>
      <?php if (!$refList): ?>
        <div class="text-slate-500 text-sm text-center py-4">No referrals yet. Share your code!</div>
      <?php else: ?>
      <table style="width:100%;border-collapse:collapse;font-size:.83rem;">
        <thead><tr>
          <th style="text-align:left;padding:.5rem .6rem;font-size:.72rem;color:var(--muted);border-bottom:1px solid var(--border);">Name</th>
          <th style="text-align:left;padding:.5rem .6rem;font-size:.72rem;color:var(--muted);border-bottom:1px solid var(--border);">Status</th>
          <th style="text-align:left;padding:.5rem .6rem;font-size:.72rem;color:var(--muted);border-bottom:1px solid var(--border);">Joined</th>
        </tr></thead>
        <tbody>
        <?php foreach ($refList as $r): ?>
        <tr>
          <td style="padding:.5rem .6rem;"><?= e($r['full_name']) ?></td>
          <td style="padding:.5rem .6rem;"><span style="padding:.18rem .5rem;border-radius:5px;font-size:.68rem;font-weight:700;text-transform:uppercase;background:<?= $r['status']==='active'?'rgba(16,185,129,.15)':'rgba(245,158,11,.15)' ?>;color:<?= $r['status']==='active'?'#34d399':'#fbbf24' ?>;"><?= $r['status'] ?></span></td>
          <td style="padding:.5rem .6rem;font-size:.75rem;color:var(--muted);"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- ════════════════════════════════════════════════════ -->
  <!-- PROFILE PAGE                                        -->
  <!-- ════════════════════════════════════════════════════ -->
  <?php elseif ($page === 'profile'): ?>
  <div style="max-width:600px;">
    <h1 style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;margin-bottom:1.5rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;">⚙️ Profile Settings</h1>

    <!-- Profile card -->
    <div class="card mb-5" style="display:flex;align-items:center;gap:1.25rem;">
      <div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:1.75rem;flex-shrink:0;">
        <?= strtoupper(substr($user['full_name'],0,1)) ?>
      </div>
      <div>
        <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:1.1rem;"><?= e($user['full_name']) ?></div>
        <div style="font-size:.83rem;color:var(--muted);"><?= e($user['phone']) ?></div>
        <div style="display:flex;gap:.5rem;margin-top:.4rem;flex-wrap:wrap;">
          <span style="font-size:.72rem;padding:.15rem .5rem;border-radius:5px;background:rgba(108,99,255,.15);color:#a78bfa;font-weight:700;">⭐ <?= number_format($user['points'],1) ?> Pts</span>
          <span style="font-size:.72rem;padding:.15rem .5rem;border-radius:5px;background:rgba(16,185,129,.15);color:#34d399;font-weight:700;">💰 Rs.<?= number_format($user['balance_lkr'],2) ?></span>
          <span style="font-size:.72rem;padding:.15rem .5rem;border-radius:5px;background:rgba(<?= $user['status']==='active'?'16,185,129':'245,158,11' ?>,.15);color:<?= $user['status']==='active'?'#34d399':'#fbbf24' ?>;font-weight:700;"><?= strtoupper($user['status']) ?></span>
        </div>
      </div>
    </div>

    <!-- Update Name -->
    <div class="card mb-4">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">✏️ Update Display Name</div>
      <form method="POST" action="dashboard.php?page=profile">
        <input type="hidden" name="update_profile" value="1">
        <div class="mb-4">
          <label>Full Name</label>
          <input class="inp" type="text" name="full_name" value="<?= e($user['full_name']) ?>" required>
        </div>
        <button type="submit" class="btn-primary">Save Name</button>
      </form>
    </div>

    <!-- Change Password -->
    <div class="card mb-4">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">🔐 Change Password</div>
      <form method="POST" action="dashboard.php?page=profile">
        <input type="hidden" name="update_profile" value="1">
        <div class="mb-4">
          <label>Current Password</label>
          <input class="inp" type="password" name="current_password" placeholder="••••••••" required>
        </div>
        <div class="mb-4">
          <label>New Password <span style="color:var(--muted)">(min 6 chars)</span></label>
          <input class="inp" type="password" name="new_password" placeholder="••••••••">
        </div>
        <button type="submit" class="btn-primary">Update Password</button>
      </form>
    </div>

    <!-- Account Info (read-only) -->
    <div class="card" style="font-size:.83rem;color:var(--muted);">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;color:var(--text);margin-bottom:.85rem;">📋 Account Info</div>
      <div class="flex flex-col gap-2">
        <div class="flex justify-between"><span>Phone</span><span style="color:var(--text);"><?= e($user['phone']) ?></span></div>
        <div class="flex justify-between"><span>Referral Code</span><span style="color:var(--accent2);font-weight:700;"><?= e($user['referral_code']) ?></span></div>
        <div class="flex justify-between"><span>Member Since</span><span style="color:var(--text);"><?= date('d F Y', strtotime($user['created_at'])) ?></span></div>
        <div class="flex justify-between"><span>Last Active</span><span style="color:var(--text);"><?= $user['last_seen'] ? date('d M Y, H:i', strtotime($user['last_seen'])) : 'Now' ?></span></div>
        <div class="flex justify-between"><span>Tasks Completed</span><span style="color:var(--text);"><?= $totalDone ?></span></div>
        <div class="flex justify-between"><span>Referrals Made</span><span style="color:var(--text);"><?= $refCount ?></span></div>
      </div>
    </div>
  </div>

  <?php endif; ?>
</main>

<!-- ── Bottom Nav (Mobile) ───────────────────────────── -->
<nav class="bottom-nav">
  <a href="dashboard.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:<?= $page==='home'?'var(--accent)':'#94a3b8' ?>;text-decoration:none;font-size:.65rem;">
    <span style="font-size:1.2rem;">🏠</span>Home
  </a>
  <a href="promote.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;">
    <span style="font-size:1.2rem;">🚀</span>Boost
  </a>
  <a href="wallet.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;">
    <span style="font-size:1.2rem;">💰</span>Wallet
  </a>
  <a href="chat.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;">
    <span style="font-size:1.2rem;">💬</span>Chat
  </a>
  <a href="dashboard.php?page=profile" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:<?= $page==='profile'?'var(--accent)':'#94a3b8' ?>;text-decoration:none;font-size:.65rem;">
    <span style="font-size:1.2rem;">👤</span>Profile
  </a>
</nav>

<script>
function openSidebar(){
  document.getElementById('sidebar').classList.add('open');
  document.getElementById('overlay').classList.add('show');
}
function closeSidebar(){
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('overlay').classList.remove('show');
}
</script>
</body>
</html>
