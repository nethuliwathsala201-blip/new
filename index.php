<?php
// ============================================================
// SocialBoost Pro — admin/index.php
// God-Mode Admin Dashboard
// ============================================================
require_once __DIR__ . '/_guard.php';

// ── Platform Stats ────────────────────────────────────────
$stats = [
    'total_users'     => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'active_users'    => $pdo->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn(),
    'pending_users'   => $pdo->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn(),
    'total_tasks'     => $pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn(),
    'active_tasks'    => $pdo->query("SELECT COUNT(*) FROM tasks WHERE status='active'")->fetchColumn(),
    'pending_slips'   => $pdo->query("SELECT COUNT(*) FROM transactions WHERE type='deposit' AND status='pending'")->fetchColumn(),
    'pending_withd'   => $pdo->query("SELECT COUNT(*) FROM withdrawals WHERE status='pending'")->fetchColumn(),
    'total_pts'       => $pdo->query("SELECT SUM(points) FROM users")->fetchColumn() ?? 0,
    'total_balance'   => $pdo->query("SELECT SUM(balance_lkr) FROM users")->fetchColumn() ?? 0,
    'chat_msgs'       => $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE is_deleted=0")->fetchColumn(),
];

// ── Recent Activity ───────────────────────────────────────
$recentUsers = $pdo->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 8")->fetchAll();
$recentTxns  = $pdo->query("SELECT t.*, u.full_name FROM transactions t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC LIMIT 10")->fetchAll();

// ── Daily Tasks Chart Data (last 7 days) ─────────────────
$chartData = $pdo->query("
    SELECT DATE(completed_at) as d, COUNT(*) as cnt
    FROM task_completions
    WHERE completed_at >= CURDATE() - INTERVAL 7 DAY AND status='approved'
    GROUP BY DATE(completed_at) ORDER BY d ASC
")->fetchAll();
$chartLabels = array_column($chartData, 'd');
$chartValues = array_column($chartData, 'cnt');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<title>Admin Dashboard — <?= SITE_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js?v=<?= V ?>"></script>
<style>
:root{--bg:#03060a;--sidebar:rgba(255,255,255,.025);--glass:rgba(255,255,255,.035);--border:rgba(255,255,255,.06);--accent:#ff4d4d;--accent2:#ff8c00;--text:#e2e8f0;--muted:#475569;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;min-height:100vh;display:flex;}
.sidebar{width:240px;flex-shrink:0;background:var(--sidebar);border-right:1px solid var(--border);position:fixed;top:0;left:0;height:100vh;display:flex;flex-direction:column;z-index:100;}
.main{margin-left:240px;flex:1;padding:2rem;min-height:100vh;}
@media(max-width:768px){.sidebar{display:none;}.main{margin-left:0;padding:1rem;}}
.logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.2rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;padding:1.5rem 1.25rem .5rem;display:flex;align-items:center;gap:.5rem;}
.admin-badge{font-family:'DM Sans',sans-serif;font-size:.65rem;background:rgba(255,77,77,.15);color:#f87171;padding:.15rem .45rem;border-radius:999px;font-weight:600;-webkit-text-fill-color:#f87171;}
.nav-section{padding:.4rem .75rem;font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:2px;color:var(--muted);margin-top:.5rem;}
.nav-item{display:flex;align-items:center;gap:.65rem;padding:.65rem 1.1rem;border-radius:10px;margin:.1rem .4rem;color:#94a3b8;text-decoration:none;font-size:.83rem;font-weight:500;transition:all .2s;}
.nav-item:hover,.nav-item.active{background:rgba(255,77,77,.1);color:var(--accent);}
.nav-item .icon{font-size:1rem;width:18px;text-align:center;}
.page-title{font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:1.5rem;}
.stat-card{background:var(--glass);border:1px solid var(--border);border-radius:16px;padding:1.25rem;position:relative;overflow:hidden;}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:16px 16px 0 0;}
.stat-num{font-family:'Syne',sans-serif;font-size:1.75rem;font-weight:800;line-height:1;}
.stat-lbl{font-size:.72rem;color:var(--muted);margin-top:.25rem;font-weight:500;text-transform:uppercase;letter-spacing:.5px;}
.card{background:var(--glass);border:1px solid var(--border);border-radius:16px;padding:1.25rem;}
.badge{display:inline-block;padding:.18rem .5rem;border-radius:5px;font-size:.68rem;font-weight:700;text-transform:uppercase;}
.s-pending{background:rgba(245,158,11,.15);color:#fbbf24;}
.s-active{background:rgba(16,185,129,.15);color:#34d399;}
.s-approved{background:rgba(16,185,129,.15);color:#34d399;}
.s-rejected{background:rgba(239,68,68,.15);color:#f87171;}
.s-banned{background:rgba(239,68,68,.15);color:#f87171;}
table{width:100%;border-collapse:collapse;}
th{font-size:.72rem;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);padding:.6rem .75rem;text-align:left;border-bottom:1px solid var(--border);}
td{font-size:.82rem;padding:.6rem .75rem;border-bottom:1px solid rgba(255,255,255,.03);}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(255,255,255,.015);}
.logout-btn{display:flex;align-items:center;gap:.65rem;padding:.65rem 1.1rem;color:#f87171;text-decoration:none;font-size:.83rem;margin:.1rem .4rem;border-radius:10px;cursor:pointer;background:none;border:none;width:calc(100% - .8rem);transition:background .2s;}
.logout-btn:hover{background:rgba(239,68,68,.1);}
.alert-dot{width:8px;height:8px;background:var(--accent);border-radius:50%;display:inline-block;margin-left:.3rem;animation:pulse 2s infinite;}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
</style>
</head>
<body>
<!-- Sidebar -->
<aside class="sidebar">
  <div class="logo">⚡ <?= SITE_NAME ?> <span class="admin-badge">ADMIN</span></div>
  <div style="padding:.4rem 1.25rem .75rem;font-size:.75rem;color:var(--muted);">
    Logged in as <strong style="color:var(--text);"><?= e($adminUser['username']) ?></strong>
  </div>
  <nav style="flex:1;overflow-y:auto;">
    <div class="nav-section">Control Panel</div>
    <?php adminNav('index'); ?>
  </nav>
  <div style="padding:.5rem .4rem;">
    <a href="logout.php" class="logout-btn">🚪 Logout</a>
  </div>
</aside>

<!-- Main -->
<main class="main">
  <div class="page-title">🏠 God-Mode Dashboard</div>
  <?php renderFlash(); ?>

  <!-- Alerts -->
  <?php if ($stats['pending_slips'] > 0 || $stats['pending_withd'] > 0 || $stats['pending_users'] > 0): ?>
  <div style="background:rgba(255,77,77,.08);border:1px solid rgba(255,77,77,.2);border-radius:12px;padding:.85rem 1.1rem;margin-bottom:1.5rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;font-size:.83rem;">
    <span style="font-weight:700;color:#f87171;">⚠ Pending Actions:</span>
    <?php if($stats['pending_users']>0): ?><a href="manage.php?s=users" style="color:#fbbf24;text-decoration:none;font-weight:600;"><?= $stats['pending_users'] ?> Users<span class="alert-dot"></span></a><?php endif; ?>
    <?php if($stats['pending_slips']>0): ?><a href="manage.php?s=slips" style="color:#fbbf24;text-decoration:none;font-weight:600;"><?= $stats['pending_slips'] ?> Slips<span class="alert-dot"></span></a><?php endif; ?>
    <?php if($stats['pending_withd']>0): ?><a href="manage.php?s=withdrawals" style="color:#fbbf24;text-decoration:none;font-weight:600;"><?= $stats['pending_withd'] ?> Withdrawals<span class="alert-dot"></span></a><?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Stats Grid -->
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 mb-6">
    <?php $statCards = [
      ['👥','Total Users',$stats['total_users'],'#6c63ff'],
      ['✅','Active Users',$stats['active_users'],'#10b981'],
      ['⏳','Pending Users',$stats['pending_users'],'#f59e0b'],
      ['🎮','Active Tasks',$stats['active_tasks'],'#00d4ff'],
      ['💳','Pending Slips',$stats['pending_slips'],'#f87171'],
      ['💸','Pending Withd.',$stats['pending_withd'],'#f87171'],
      ['⭐','Total Points',number_format($stats['total_pts']),'#a78bfa'],
      ['💰','Total LKR','Rs.'.number_format($stats['total_balance'],2),'#34d399'],
    ]; foreach($statCards as [$ic,$lb,$vl,$cl]): ?>
    <div class="stat-card">
      <div style="font-size:1.3rem;margin-bottom:.25rem;"><?= $ic ?></div>
      <div class="stat-num" style="color:<?= $cl ?>"><?= $vl ?></div>
      <div class="stat-lbl"><?= $lb ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
    <!-- Chart -->
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">📊 Task Completions (Last 7 Days)</div>
      <canvas id="taskChart" height="200"></canvas>
    </div>

    <!-- Quick Actions -->
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">⚡ Quick Actions</div>
      <div class="grid grid-cols-2 gap-3">
        <?php $qa = [
          ['manage.php?s=users&filter=pending','⏳ Approve Users','#f59e0b'],
          ['manage.php?s=slips','💳 Verify Slips','#6c63ff'],
          ['manage.php?s=withdrawals','💸 Process Withdrawals','#10b981'],
          ['manage.php?s=leaderboard','🏆 Award Leaderboard','#f87171'],
          ['manage.php?s=tasks','🎮 Manage Tasks','#00d4ff'],
          ['manage.php?s=chat','💬 Moderate Chat','#a78bfa'],
        ]; foreach($qa as [$href,$lbl,$clr]): ?>
        <a href="<?= $href ?>" style="background:rgba(255,255,255,.03);border:1px solid var(--border);border-radius:10px;padding:.9rem;text-align:center;text-decoration:none;font-size:.82rem;font-weight:600;color:<?= $clr ?>;transition:all .2s;display:block;" onmouseover="this.style.background='rgba(255,255,255,.07)'" onmouseout="this.style.background='rgba(255,255,255,.03)'"><?= $lbl ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <!-- Recent Users -->
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:.85rem;">🆕 Recent Registrations</div>
      <table>
        <thead><tr><th>Name</th><th>Phone</th><th>Status</th><th>Joined</th></tr></thead>
        <tbody>
        <?php foreach ($recentUsers as $u): ?>
        <tr>
          <td><?= e($u['full_name']) ?></td>
          <td style="color:var(--muted);"><?= e($u['phone']) ?></td>
          <td><span class="badge s-<?= $u['status'] ?>"><?= $u['status'] ?></span></td>
          <td style="color:var(--muted);font-size:.75rem;"><?= date('d M', strtotime($u['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <a href="manage.php?s=users" style="display:block;text-align:center;margin-top:.75rem;font-size:.8rem;color:var(--accent);text-decoration:none;font-weight:600;">View All →</a>
    </div>

    <!-- Recent Transactions -->
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:.85rem;">📋 Recent Transactions</div>
      <table>
        <thead><tr><th>User</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recentTxns as $tx):
          $isPos = in_array($tx['type'],['deposit','earn','referral_commission','reward']);
          $clr = $isPos ? '#34d399' : '#f87171';
          $unit = $tx['currency']==='points' ? 'Pts' : 'LKR';
        ?>
        <tr>
          <td><?= e(explode(' ',$tx['full_name'])[0]) ?></td>
          <td style="text-transform:capitalize;color:var(--muted);font-size:.75rem;"><?= e(str_replace('_',' ',$tx['type'])) ?></td>
          <td style="font-family:'Syne',sans-serif;font-weight:700;color:<?= $clr ?>"><?= number_format(abs($tx['amount']),1) ?> <?= $unit ?></td>
          <td><span class="badge s-<?= $tx['status'] ?>"><?= $tx['status'] ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
new Chart(document.getElementById('taskChart'),{
  type:'bar',
  data:{
    labels: <?= json_encode($chartLabels ?: ['No data']) ?>,
    datasets:[{
      label:'Completions',
      data: <?= json_encode($chartValues ?: [0]) ?>,
      backgroundColor:'rgba(255,77,77,.25)',
      borderColor:'#ff4d4d',
      borderWidth:2,
      borderRadius:6,
    }]
  },
  options:{
    responsive:true,
    plugins:{legend:{display:false}},
    scales:{
      x:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'#475569',font:{size:11}}},
      y:{grid:{color:'rgba(255,255,255,.04)'},ticks:{color:'#475569',font:{size:11}},beginAtZero:true}
    }
  }
});
</script>
</body>
</html>
