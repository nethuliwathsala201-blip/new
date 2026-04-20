<?php
// ============================================================
// SocialBoost Pro — admin/manage.php
// User approval · Slip verification · Chat mod · Withdrawals · Leaderboard · Tasks
// ============================================================
require_once __DIR__ . '/_guard.php';

$section = $_GET['s'] ?? 'users';

// ============================================================
// POST ACTIONS
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    // ── Approve / Ban / Reject User ──────────────────────
    if ($act === 'set_user_status') {
        $uid    = (int)$_POST['uid'];
        $status = $_POST['status'];
        if (in_array($status, ['active','banned','pending'])) {
            $pdo->prepare("UPDATE users SET status=? WHERE id=?")->execute([$status, $uid]);
            if ($status === 'active') {
                notify($pdo, $uid, 'Account Approved!', 'Your account has been approved. Welcome to ' . SITE_NAME . '!');
            } elseif ($status === 'banned') {
                notify($pdo, $uid, 'Account Suspended', 'Your account has been suspended. Contact support for assistance.');
            }
            redirect("manage.php?s=users", "User #$uid status set to $status.", 'success');
        }
    }

    // ── Approve / Reject Deposit Slip ────────────────────
    if ($act === 'approve_deposit') {
        $tid = (int)$_POST['txn_id'];
        $pdo->beginTransaction();
        try {
            $t = $pdo->prepare("SELECT * FROM transactions WHERE id=? AND type='deposit' AND status='pending'");
            $t->execute([$tid]); $txn = $t->fetch();
            if ($txn) {
                $pts = floor($txn['amount'] / PTS_TO_LKR);
                $pdo->prepare("UPDATE transactions SET status='approved' WHERE id=?")->execute([$tid]);
                $pdo->prepare("UPDATE users SET points = points + ? WHERE id=?")->execute([$pts, $txn['user_id']]);
                notify($pdo, $txn['user_id'], 'Deposit Approved! 🎉', "Rs.{$txn['amount']} deposit approved. +$pts points credited to your account.");
            }
            $pdo->commit();
            redirect("manage.php?s=slips", "✅ Deposit approved. +$pts pts credited.", 'success');
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect("manage.php?s=slips", 'Error processing deposit.', 'error');
        }
    }
    if ($act === 'reject_deposit') {
        $tid  = (int)$_POST['txn_id'];
        $note = trim($_POST['note'] ?? 'Slip rejected by admin.');
        $pdo->prepare("UPDATE transactions SET status='rejected' WHERE id=? AND type='deposit'")->execute([$tid]);
        $t = $pdo->prepare("SELECT user_id FROM transactions WHERE id=?");
        $t->execute([$tid]); $row = $t->fetch();
        if ($row) notify($pdo, $row['user_id'], 'Deposit Rejected', $note);
        redirect("manage.php?s=slips", "Deposit rejected.", 'warning');
    }

    // ── Approve / Reject Withdrawal ──────────────────────
    if ($act === 'approve_withdrawal') {
        $wid = (int)$_POST['wid'];
        $pdo->prepare("UPDATE withdrawals SET status='approved',updated_at=NOW() WHERE id=?")->execute([$wid]);
        $w = $pdo->prepare("SELECT * FROM withdrawals WHERE id=?");
        $w->execute([$wid]); $wd = $w->fetch();
        $pdo->prepare("UPDATE transactions SET status='approved' WHERE user_id=? AND type='withdraw' AND status='pending' ORDER BY id DESC LIMIT 1")->execute([$wd['user_id']]);
        notify($pdo, $wd['user_id'], 'Withdrawal Approved! 💸', "Rs.{$wd['amount_lkr']} has been sent to your bank account ({$wd['bank_name']}).");
        redirect("manage.php?s=withdrawals", "✅ Withdrawal approved & marked as paid.", 'success');
    }
    if ($act === 'reject_withdrawal') {
        $wid  = (int)$_POST['wid'];
        $note = trim($_POST['note'] ?? 'Rejected by admin.');
        $w = $pdo->prepare("SELECT * FROM withdrawals WHERE id=?");
        $w->execute([$wid]); $wd = $w->fetch();
        if ($wd) {
            // Refund balance
            $pdo->prepare("UPDATE users SET balance_lkr = balance_lkr + ? WHERE id=?")->execute([$wd['amount_lkr'], $wd['user_id']]);
            $pdo->prepare("UPDATE withdrawals SET status='rejected',admin_note=?,updated_at=NOW() WHERE id=?")->execute([$note, $wid]);
            $pdo->prepare("UPDATE transactions SET status='rejected' WHERE user_id=? AND type='withdraw' AND status='pending' ORDER BY id DESC LIMIT 1")->execute([$wd['user_id']]);
            notify($pdo, $wd['user_id'], 'Withdrawal Rejected', $note . ' — Rs.' . number_format($wd['amount_lkr'],2) . ' has been refunded to your balance.');
        }
        redirect("manage.php?s=withdrawals", "Withdrawal rejected & amount refunded.", 'warning');
    }

    // ── Delete Chat Message ───────────────────────────────
    if ($act === 'del_chat') {
        $mid = (int)$_POST['mid'];
        $pdo->prepare("UPDATE chat_messages SET is_deleted=1 WHERE id=?")->execute([$mid]);
        redirect("manage.php?s=chat", "Message deleted.", 'success');
    }

    // ── Award Leaderboard ─────────────────────────────────
    if ($act === 'award_leader') {
        $uid    = (int)$_POST['uid'];
        $amount = (float)$_POST['reward_lkr'];
        $note   = trim($_POST['note'] ?? 'Daily top earner reward');
        if ($amount < LEADER_MIN || $amount > LEADER_MAX) {
            redirect("manage.php?s=leaderboard", "Amount must be Rs." . LEADER_MIN . "–" . LEADER_MAX, 'error');
        }
        $pdo->prepare("UPDATE users SET balance_lkr = balance_lkr + ? WHERE id=?")->execute([$amount, $uid]);
        $pdo->prepare("INSERT INTO leaderboard_rewards (user_id,reward_lkr,note,awarded_by) VALUES (?,?,?,?)")
            ->execute([$uid, $amount, $note, $_SESSION['admin_id']]);
        $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status) VALUES (?,?,?,?,'Leaderboard reward','approved')")
            ->execute([$uid, 'reward', $amount, 'lkr']);
        notify($pdo, $uid, '🏆 Leaderboard Reward!', "Congratulations! You received Rs.$amount as a daily leaderboard reward!");
        redirect("manage.php?s=leaderboard", "✅ Rewarded Rs.$amount to user #$uid", 'success');
    }

    // ── Adjust User Points/Balance ────────────────────────
    if ($act === 'adjust_balance') {
        $uid   = (int)$_POST['uid'];
        $type  = $_POST['adj_type'];
        $delta = (float)$_POST['delta'];
        $note  = trim($_POST['note'] ?? 'Admin adjustment');
        if ($type === 'points') {
            $pdo->prepare("UPDATE users SET points = GREATEST(0, points + ?) WHERE id=?")->execute([$delta, $uid]);
            notify($pdo, $uid, 'Points Adjusted', "Admin adjusted your points by " . ($delta > 0 ? "+$delta" : $delta) . " Pts. ($note)");
        } else {
            $pdo->prepare("UPDATE users SET balance_lkr = GREATEST(0, balance_lkr + ?) WHERE id=?")->execute([$delta, $uid]);
            notify($pdo, $uid, 'Balance Adjusted', "Admin adjusted your LKR balance by " . ($delta > 0 ? "+Rs.$delta" : "Rs.$delta") . ". ($note)");
        }
        redirect("manage.php?s=users", "✅ Adjusted $type by $delta for user #$uid", 'success');
    }

    // ── Set Task Status ───────────────────────────────────
    if ($act === 'set_task_status') {
        $tid    = (int)$_POST['tid'];
        $status = $_POST['status'];
        if (in_array($status, ['active','paused','completed','rejected'])) {
            $pdo->prepare("UPDATE tasks SET status=? WHERE id=?")->execute([$status, $tid]);
            redirect("manage.php?s=tasks", "Task #$tid set to $status.", 'success');
        }
    }

    // ── Delete Task ───────────────────────────────────────
    if ($act === 'delete_task') {
        $tid = (int)$_POST['tid'];
        $pdo->prepare("DELETE FROM tasks WHERE id=?")->execute([$tid]);
        redirect("manage.php?s=tasks", "Task deleted.", 'success');
    }
}

// ============================================================
// DATA FETCH PER SECTION
// ============================================================
$data = [];
switch ($section) {
    case 'users':
        $filter = $_GET['filter'] ?? '';
        $where  = $filter ? "WHERE status='$filter'" : '';
        $data['users'] = $pdo->query("SELECT * FROM users $where ORDER BY created_at DESC")->fetchAll();
        break;
    case 'slips':
        $data['slips'] = $pdo->query("
            SELECT t.*, u.full_name, u.phone
            FROM transactions t JOIN users u ON u.id=t.user_id
            WHERE t.type='deposit' ORDER BY t.status ASC, t.created_at DESC")->fetchAll();
        break;
    case 'withdrawals':
        $data['withdrawals'] = $pdo->query("
            SELECT w.*, u.full_name, u.phone
            FROM withdrawals w JOIN users u ON u.id=w.user_id
            ORDER BY w.status ASC, w.created_at DESC")->fetchAll();
        break;
    case 'tasks':
        $data['tasks'] = $pdo->query("
            SELECT t.*, u.full_name as owner_name
            FROM tasks t JOIN users u ON u.id=t.owner_id
            ORDER BY t.created_at DESC")->fetchAll();
        break;
    case 'chat':
        $data['messages'] = $pdo->query("
            SELECT cm.*, u.full_name, u.phone
            FROM chat_messages cm JOIN users u ON u.id=cm.user_id
            WHERE cm.is_deleted=0 ORDER BY cm.created_at DESC LIMIT 100")->fetchAll();
        break;
    case 'leaderboard':
        $data['leaders'] = $pdo->query("
            SELECT u.id, u.full_name, u.phone, COUNT(tc.id) as done
            FROM task_completions tc JOIN users u ON u.id=tc.user_id
            WHERE DATE(tc.completed_at) = CURDATE() AND tc.status='approved'
            GROUP BY tc.user_id ORDER BY done DESC LIMIT 10")->fetchAll();
        $data['pastRewards'] = $pdo->query("
            SELECT lr.*, u.full_name FROM leaderboard_rewards lr
            JOIN users u ON u.id=lr.user_id ORDER BY lr.awarded_at DESC LIMIT 20")->fetchAll();
        break;
}

$pageTitles = [
    'users'       => '👥 Manage Users',
    'slips'       => '💳 Verify Deposits',
    'withdrawals' => '💸 Process Withdrawals',
    'tasks'       => '🎮 Task Management',
    'chat'        => '💬 Chat Moderation',
    'leaderboard' => '🏆 Leaderboard Rewards',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<title><?= e($pageTitles[$section] ?? 'Manage') ?> — <?= SITE_NAME ?> Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{--bg:#03060a;--sidebar:rgba(255,255,255,.025);--glass:rgba(255,255,255,.035);--border:rgba(255,255,255,.06);--accent:#ff4d4d;--accent2:#ff8c00;--text:#e2e8f0;--muted:#475569;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;min-height:100vh;display:flex;}
.sidebar{width:240px;flex-shrink:0;background:var(--sidebar);border-right:1px solid var(--border);position:fixed;top:0;left:0;height:100vh;display:flex;flex-direction:column;z-index:100;overflow-y:auto;}
.main{margin-left:240px;flex:1;padding:2rem;min-height:100vh;}
@media(max-width:768px){.sidebar{display:none;}.main{margin-left:0;padding:1rem;}}
.logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.2rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;padding:1.5rem 1.25rem .5rem;}
.nav-section{padding:.4rem .75rem;font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:2px;color:var(--muted);margin-top:.5rem;}
.nav-item{display:flex;align-items:center;gap:.65rem;padding:.65rem 1.1rem;border-radius:10px;margin:.1rem .4rem;color:#94a3b8;text-decoration:none;font-size:.83rem;font-weight:500;transition:all .2s;}
.nav-item:hover,.nav-item.active{background:rgba(255,77,77,.1);color:var(--accent);}
.nav-item .icon{font-size:1rem;width:18px;text-align:center;}
.page-title{font-family:'Syne',sans-serif;font-weight:800;font-size:1.4rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:1.5rem;}
.card{background:var(--glass);border:1px solid var(--border);border-radius:16px;padding:1.25rem;margin-bottom:1.25rem;}
.badge{display:inline-block;padding:.18rem .5rem;border-radius:5px;font-size:.68rem;font-weight:700;text-transform:uppercase;}
.s-pending{background:rgba(245,158,11,.15);color:#fbbf24;}
.s-active,.s-approved{background:rgba(16,185,129,.15);color:#34d399;}
.s-rejected,.s-banned{background:rgba(239,68,68,.15);color:#f87171;}
.s-completed{background:rgba(0,212,255,.15);color:#00d4ff;}
.s-paused{background:rgba(148,163,184,.1);color:#94a3b8;}
.btn{padding:.38rem .85rem;border-radius:8px;font-size:.78rem;font-weight:700;cursor:pointer;border:none;transition:all .2s;white-space:nowrap;}
.btn-green{background:rgba(16,185,129,.15);color:#34d399;}.btn-green:hover{background:rgba(16,185,129,.3);}
.btn-red{background:rgba(239,68,68,.12);color:#f87171;}.btn-red:hover{background:rgba(239,68,68,.25);}
.btn-blue{background:rgba(108,99,255,.15);color:#a78bfa;}.btn-blue:hover{background:rgba(108,99,255,.3);}
.btn-orange{background:rgba(245,158,11,.15);color:#fbbf24;}.btn-orange:hover{background:rgba(245,158,11,.3);}
table{width:100%;border-collapse:collapse;font-size:.82rem;}
th{font-size:.7rem;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:var(--muted);padding:.55rem .75rem;text-align:left;border-bottom:1px solid var(--border);}
td{padding:.55rem .75rem;border-bottom:1px solid rgba(255,255,255,.03);vertical-align:middle;}
tr:last-child td{border-bottom:none;}
tr:hover td{background:rgba(255,255,255,.015);}
.inp{background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:8px;padding:.45rem .75rem;color:var(--text);font-size:.82rem;outline:none;}
.inp:focus{border-color:var(--accent);}
.filter-tabs{display:flex;gap:.5rem;margin-bottom:1rem;flex-wrap:wrap;}
.f-tab{padding:.4rem .85rem;border-radius:8px;border:1px solid var(--border);background:var(--glass);color:#94a3b8;cursor:pointer;font-size:.78rem;text-decoration:none;transition:all .2s;}
.f-tab:hover,.f-tab.active{background:rgba(255,77,77,.12);border-color:rgba(255,77,77,.3);color:var(--accent);}
.logout-btn{display:flex;align-items:center;gap:.65rem;padding:.65rem 1.1rem;color:#f87171;text-decoration:none;font-size:.83rem;margin:.1rem .4rem;border-radius:10px;background:none;border:none;width:calc(100% - .8rem);transition:background .2s;cursor:pointer;}
.logout-btn:hover{background:rgba(239,68,68,.1);}
.slip-img{max-width:80px;max-height:60px;border-radius:6px;cursor:pointer;border:1px solid var(--border);transition:transform .2s;}
.slip-img:hover{transform:scale(1.1);}
/* Modal */
.modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:999;align-items:center;justify-content:center;}
.modal.show{display:flex;}
.modal-box{background:#0c111a;border:1px solid var(--border);border-radius:16px;padding:2rem;max-width:380px;width:90%;}
::-webkit-scrollbar{width:3px}::-webkit-scrollbar-thumb{background:var(--accent)}
</style>
</head>
<body>
<aside class="sidebar">
  <div class="logo">⚡ <?= SITE_NAME ?></div>
  <div style="padding:.25rem 1.25rem .75rem;font-size:.72rem;color:var(--muted);">Admin: <strong style="color:var(--text);"><?= e($adminUser['username']) ?></strong></div>
  <nav style="flex:1;">
    <div class="nav-section">Control Panel</div>
    <?php adminNav($section === 'slips' ? 'slips' : ($section === 'withdrawals' ? 'withd' : ($section === 'leaderboard' ? 'leaders' : $section))); ?>
  </nav>
  <div style="padding:.5rem .4rem;">
    <a href="logout.php" class="logout-btn">🚪 Logout</a>
  </div>
</aside>

<main class="main">
  <a href="index.php" style="display:inline-flex;align-items:center;gap:.3rem;color:var(--muted);text-decoration:none;font-size:.82rem;margin-bottom:1.25rem;">← Dashboard</a>
  <div class="page-title"><?= e($pageTitles[$section] ?? 'Manage') ?></div>
  <?php renderFlash(); ?>

  <?php
  // ============================================================
  // SECTION: USERS
  // ============================================================
  if ($section === 'users'):
    $filter = $_GET['filter'] ?? '';
  ?>
  <div class="filter-tabs">
    <a href="?s=users" class="f-tab <?= !$filter?'active':'' ?>">All (<?= count($data['users']) ?>)</a>
    <a href="?s=users&filter=pending"  class="f-tab <?= $filter==='pending'?'active':'' ?>">⏳ Pending</a>
    <a href="?s=users&filter=active"   class="f-tab <?= $filter==='active'?'active':'' ?>">✅ Active</a>
    <a href="?s=users&filter=banned"   class="f-tab <?= $filter==='banned'?'active':'' ?>">🚫 Banned</a>
  </div>
  <div class="card" style="overflow-x:auto;">
  <table>
    <thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Points</th><th>Balance</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($data['users'] as $u): ?>
    <tr>
      <td style="color:var(--muted);font-size:.75rem;"><?= $u['id'] ?></td>
      <td><strong><?= e($u['full_name']) ?></strong></td>
      <td style="color:var(--muted);font-size:.78rem;"><?= e($u['phone']) ?></td>
      <td style="color:#a78bfa;font-weight:700;font-family:'Syne',sans-serif;"><?= number_format($u['points'],1) ?></td>
      <td style="color:#34d399;font-weight:700;">Rs.<?= number_format($u['balance_lkr'],2) ?></td>
      <td><span class="badge s-<?= $u['status'] ?>"><?= $u['status'] ?></span></td>
      <td style="color:var(--muted);font-size:.72rem;"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
      <td>
        <div style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center;">
          <?php if($u['status']==='pending'||$u['status']==='banned'): ?>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="set_user_status">
            <input type="hidden" name="uid" value="<?= $u['id'] ?>">
            <input type="hidden" name="status" value="active">
            <button class="btn btn-green" type="submit">✅ Approve</button>
          </form>
          <?php endif; ?>
          <?php if($u['status']==='active'||$u['status']==='pending'): ?>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="set_user_status">
            <input type="hidden" name="uid" value="<?= $u['id'] ?>">
            <input type="hidden" name="status" value="banned">
            <button class="btn btn-red" type="submit" onclick="return confirm('Ban this user?')">🚫 Ban</button>
          </form>
          <?php endif; ?>
          <button class="btn btn-blue" onclick="showAdjust(<?= $u['id'] ?>, '<?= e(addslashes($u['full_name'])) ?>')">⚙ Adjust</button>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <!-- Adjust modal -->
  <div class="modal" id="adjustModal">
    <div class="modal-box">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:1rem;margin-bottom:.35rem;">⚙️ Adjust Balance</div>
      <div style="font-size:.82rem;color:var(--muted);margin-bottom:1rem;" id="adjustName"></div>
      <form method="POST">
        <input type="hidden" name="act" value="adjust_balance">
        <input type="hidden" name="uid" id="adjustUid">
        <div style="margin-bottom:.75rem;">
          <label style="font-size:.75rem;color:var(--muted);display:block;margin-bottom:.3rem;">Type</label>
          <select class="inp" name="adj_type" style="width:100%;">
            <option value="points">Points</option>
            <option value="lkr">LKR Balance</option>
          </select>
        </div>
        <div style="margin-bottom:.75rem;">
          <label style="font-size:.75rem;color:var(--muted);display:block;margin-bottom:.3rem;">Delta (use negative to deduct)</label>
          <input class="inp" type="number" name="delta" step="0.01" style="width:100%;" placeholder="+100 or -50" required>
        </div>
        <div style="margin-bottom:1rem;">
          <label style="font-size:.75rem;color:var(--muted);display:block;margin-bottom:.3rem;">Note</label>
          <input class="inp" type="text" name="note" style="width:100%;" placeholder="Admin adjustment" value="Admin adjustment">
        </div>
        <div style="display:flex;gap:.5rem;">
          <button type="submit" class="btn btn-orange" style="flex:1;">Apply</button>
          <button type="button" onclick="document.getElementById('adjustModal').classList.remove('show')" class="btn btn-red" style="flex:1;">Cancel</button>
        </div>
      </form>
    </div>
  </div>

  <?php elseif ($section === 'slips'): ?>
  <!-- ============================================================
  SECTION: DEPOSIT SLIPS
  ============================================================ -->
  <div class="card" style="overflow-x:auto;">
  <table>
    <thead><tr><th>#</th><th>User</th><th>Amount</th><th>Points</th><th>Slip</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($data['slips'] as $t): ?>
    <tr>
      <td style="color:var(--muted);"><?= $t['id'] ?></td>
      <td>
        <div style="font-weight:600;"><?= e($t['full_name']) ?></div>
        <div style="font-size:.72rem;color:var(--muted);"><?= e($t['phone']) ?></div>
      </td>
      <td style="font-weight:700;color:#34d399;">Rs.<?= number_format($t['amount'],2) ?></td>
      <td style="color:#a78bfa;font-weight:700;"><?= floor($t['amount']/PTS_TO_LKR) ?> Pts</td>
      <td>
        <?php if ($t['slip_image']): ?>
        <img src="../uploads/<?= e($t['slip_image']) ?>" class="slip-img"
             onclick="window.open('../uploads/<?= e($t['slip_image']) ?>','_blank')"
             title="Click to view full size">
        <?php else: ?>
        <span style="color:var(--muted);font-size:.72rem;">No file</span>
        <?php endif; ?>
      </td>
      <td><span class="badge s-<?= $t['status'] ?>"><?= $t['status'] ?></span></td>
      <td style="font-size:.72rem;color:var(--muted);"><?= date('d M, H:i', strtotime($t['created_at'])) ?></td>
      <td>
        <?php if($t['status']==='pending'): ?>
        <div style="display:flex;gap:.3rem;">
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="approve_deposit">
            <input type="hidden" name="txn_id" value="<?= $t['id'] ?>">
            <button class="btn btn-green" type="submit" onclick="return confirm('Approve this deposit of Rs.<?= $t['amount'] ?>?')">✅ Approve</button>
          </form>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="reject_deposit">
            <input type="hidden" name="txn_id" value="<?= $t['id'] ?>">
            <input type="hidden" name="note" value="Slip rejected. Please ensure payment is made correctly and re-submit.">
            <button class="btn btn-red" type="submit" onclick="return confirm('Reject this deposit?')">✗ Reject</button>
          </form>
        </div>
        <?php else: echo '<span style="font-size:.72rem;color:var(--muted);">—</span>'; endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$data['slips']): ?>
    <tr><td colspan="8" style="text-align:center;padding:2rem;color:var(--muted);">No deposit records found.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>

  <?php elseif ($section === 'withdrawals'): ?>
  <!-- ============================================================
  SECTION: WITHDRAWALS
  ============================================================ -->
  <div class="card" style="overflow-x:auto;">
  <table>
    <thead><tr><th>#</th><th>User</th><th>Amount</th><th>Bank Details</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($data['withdrawals'] as $w): ?>
    <tr>
      <td style="color:var(--muted);"><?= $w['id'] ?></td>
      <td>
        <div style="font-weight:600;"><?= e($w['full_name']) ?></div>
        <div style="font-size:.72rem;color:var(--muted);"><?= e($w['phone']) ?></div>
      </td>
      <td style="font-weight:700;color:#f87171;font-family:'Syne',sans-serif;">Rs.<?= number_format($w['amount_lkr'],2) ?></td>
      <td style="font-size:.78rem;">
        <div style="font-weight:600;"><?= e($w['bank_name']) ?></div>
        <div style="color:var(--muted);"><?= e($w['account_number']) ?></div>
        <div style="color:var(--muted);"><?= e($w['account_name']) ?></div>
      </td>
      <td><span class="badge s-<?= $w['status'] ?>"><?= $w['status'] ?></span></td>
      <td style="font-size:.72rem;color:var(--muted);"><?= date('d M, H:i', strtotime($w['created_at'])) ?></td>
      <td>
        <?php if($w['status']==='pending'): ?>
        <div style="display:flex;gap:.3rem;">
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="approve_withdrawal">
            <input type="hidden" name="wid" value="<?= $w['id'] ?>">
            <button class="btn btn-green" type="submit" onclick="return confirm('Confirm payment sent to <?= e(addslashes($w['account_name'])) ?>?')">✅ Paid</button>
          </form>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="reject_withdrawal">
            <input type="hidden" name="wid" value="<?= $w['id'] ?>">
            <input type="hidden" name="note" value="Withdrawal rejected. Amount has been refunded.">
            <button class="btn btn-red" type="submit" onclick="return confirm('Reject & refund Rs.<?= $w['amount_lkr'] ?>?')">✗ Reject</button>
          </form>
        </div>
        <?php elseif($w['admin_note']): ?>
        <div style="font-size:.72rem;color:var(--muted);max-width:120px;"><?= e($w['admin_note']) ?></div>
        <?php else: ?>
        <span style="font-size:.72rem;color:var(--muted);">—</span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$data['withdrawals']): ?>
    <tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--muted);">No withdrawal requests.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>

  <?php elseif ($section === 'tasks'): ?>
  <!-- ============================================================
  SECTION: TASKS
  ============================================================ -->
  <div class="filter-tabs">
    <?php foreach(['','active','paused','completed','rejected'] as $f): ?>
    <a href="?s=tasks<?= $f?"&filter=$f":'' ?>" class="f-tab <?= ($_GET['filter']??'')===$f?'active':'' ?>"><?= $f?ucfirst($f):'All' ?></a>
    <?php endforeach; ?>
  </div>
  <div class="card" style="overflow-x:auto;">
  <table>
    <thead><tr><th>#</th><th>Title</th><th>Platform</th><th>Type</th><th>Owner</th><th>Progress</th><th>Pts</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php
    $filterT = $_GET['filter'] ?? '';
    $taskRows = $filterT ? array_filter($data['tasks'], fn($t) => $t['status'] === $filterT) : $data['tasks'];
    foreach ($taskRows as $t):
      $pct = $t['target_count'] ? min(100, round($t['done_count']/$t['target_count']*100)) : 0;
      $platClr = ['youtube'=>'#ff2222','instagram'=>'#e1306c','tiktok'=>'#69c9d0','facebook'=>'#1877f2','twitter'=>'#1da1f2','other'=>'#6c63ff'][$t['platform']] ?? '#6c63ff';
    ?>
    <tr>
      <td style="color:var(--muted);"><?= $t['id'] ?></td>
      <td style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.82rem;" title="<?= e($t['title']) ?>"><?= e($t['title']) ?></td>
      <td><span class="badge" style="background:<?= $platClr ?>22;color:<?= $platClr ?>;"><?= e($t['platform']) ?></span></td>
      <td style="font-size:.75rem;color:var(--muted);text-transform:capitalize;"><?= e($t['task_type']) ?></td>
      <td style="font-size:.78rem;"><?= e($t['owner_name']) ?></td>
      <td>
        <div style="font-size:.72rem;color:var(--muted);margin-bottom:.2rem;"><?= $t['done_count'] ?>/<?= $t['target_count'] ?> (<?= $pct ?>%)</div>
        <div style="height:4px;background:rgba(255,255,255,.07);border-radius:4px;overflow:hidden;width:80px;">
          <div style="height:100%;background:var(--accent2);width:<?= $pct ?>%;border-radius:4px;"></div>
        </div>
      </td>
      <td style="color:#a78bfa;font-weight:700;"><?= $t['points_reward'] ?></td>
      <td><span class="badge s-<?= $t['status'] ?>"><?= $t['status'] ?></span></td>
      <td>
        <div style="display:flex;gap:.3rem;align-items:center;">
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="set_task_status">
            <input type="hidden" name="tid" value="<?= $t['id'] ?>">
            <select name="status" class="inp" style="font-size:.72rem;padding:.3rem .5rem;" onchange="this.form.submit()">
              <option value="active"    <?= $t['status']==='active'   ?'selected':'' ?>>Active</option>
              <option value="paused"    <?= $t['status']==='paused'   ?'selected':'' ?>>Paused</option>
              <option value="completed" <?= $t['status']==='completed'?'selected':'' ?>>Completed</option>
              <option value="rejected"  <?= $t['status']==='rejected' ?'selected':'' ?>>Rejected</option>
            </select>
          </form>
          <a href="<?= e($t['task_url']) ?>" target="_blank" rel="noopener" class="btn btn-blue" style="font-size:.7rem;padding:.3rem .6rem;">🔗</a>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="act" value="delete_task">
            <input type="hidden" name="tid" value="<?= $t['id'] ?>">
            <button type="submit" class="btn btn-red" style="font-size:.7rem;padding:.3rem .6rem;" onclick="return confirm('Permanently delete this task?')">🗑</button>
          </form>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$data['tasks']): ?>
    <tr><td colspan="9" style="text-align:center;padding:2rem;color:var(--muted);">No tasks found.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>

  <?php elseif ($section === 'chat'): ?>
  <!-- ============================================================
  SECTION: CHAT MODERATION
  ============================================================ -->
  <div class="card">
    <div style="font-size:.82rem;color:var(--muted);margin-bottom:1rem;">Showing last 100 messages. Click Delete to remove.</div>
    <div style="display:flex;flex-direction:column;gap:.5rem;">
    <?php foreach ($data['messages'] as $m): ?>
    <div style="display:flex;align-items:flex-start;gap:.75rem;padding:.75rem;background:rgba(255,255,255,.02);border:1px solid var(--border);border-radius:10px;">
      <div style="flex:1;min-width:0;">
        <div style="font-weight:600;font-size:.82rem;">
          <?= e($m['full_name']) ?>
          <span style="font-weight:400;color:var(--muted);font-size:.72rem;"><?= e($m['phone']) ?></span>
        </div>
        <div style="font-size:.875rem;margin:.25rem 0;word-break:break-word;"><?= e($m['message']) ?></div>
        <div style="font-size:.7rem;color:var(--muted);"><?= date('d M Y, H:i:s', strtotime($m['created_at'])) ?></div>
      </div>
      <form method="POST">
        <input type="hidden" name="act" value="del_chat">
        <input type="hidden" name="mid" value="<?= $m['id'] ?>">
        <button type="submit" class="btn btn-red" onclick="return confirm('Delete this message?')">🗑 Delete</button>
      </form>
    </div>
    <?php endforeach; ?>
    <?php if (!$data['messages']): ?>
    <div style="text-align:center;color:var(--muted);padding:2rem;">No messages in chat.</div>
    <?php endif; ?>
    </div>
  </div>

  <?php elseif ($section === 'leaderboard'): ?>
  <!-- ============================================================
  SECTION: LEADERBOARD REWARDS
  ============================================================ -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">🏆 Today's Top Earners</div>
      <?php if (!$data['leaders']): ?>
        <div style="color:var(--muted);text-align:center;padding:2rem;font-size:.875rem;">No task completions today yet.</div>
      <?php endif; ?>
      <?php foreach ($data['leaders'] as $i => $l):
        $medals=['🥇','🥈','🥉','4️⃣','5️⃣','6️⃣','7️⃣','8️⃣','9️⃣','🔟'];
      ?>
      <div style="display:flex;align-items:center;gap:.75rem;padding:.85rem 0;border-bottom:1px solid var(--border);">
        <span style="font-size:1.1rem;min-width:28px;"><?= $medals[$i] ?? ($i+1) ?></span>
        <div style="flex:1;">
          <div style="font-size:.875rem;font-weight:600;"><?= e($l['full_name']) ?></div>
          <div style="font-size:.72rem;color:var(--muted);"><?= e($l['phone']) ?> · <?= $l['done'] ?> tasks today</div>
        </div>
        <form method="POST" style="display:flex;align-items:center;gap:.4rem;">
          <input type="hidden" name="act" value="award_leader">
          <input type="hidden" name="uid" value="<?= $l['id'] ?>">
          <input class="inp" type="number" name="reward_lkr"
                 min="<?= LEADER_MIN ?>" max="<?= LEADER_MAX ?>"
                 value="<?= LEADER_MIN ?>"
                 style="width:80px;font-size:.8rem;padding:.3rem .5rem;">
          <input class="inp" type="text" name="note" value="Daily top earner reward" style="display:none;">
          <button type="submit" class="btn btn-orange" onclick="return confirm('Award reward to <?= e(addslashes($l['full_name'])) ?>?')">🎁 Award</button>
        </form>
      </div>
      <?php endforeach; ?>
      <div style="font-size:.72rem;color:var(--muted);margin-top:.75rem;text-align:center;">Award range: Rs.<?= LEADER_MIN ?>–<?= LEADER_MAX ?></div>
    </div>

    <div class="card">
      <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:.95rem;margin-bottom:1rem;">📋 Past Rewards</div>
      <table>
        <thead><tr><th>User</th><th>Amount</th><th>Note</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($data['pastRewards'] as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?></td>
          <td style="color:#fbbf24;font-weight:700;">Rs.<?= number_format($r['reward_lkr'],2) ?></td>
          <td style="font-size:.72rem;color:var(--muted);"><?= e($r['note']) ?></td>
          <td style="font-size:.72rem;color:var(--muted);"><?= date('d M Y', strtotime($r['awarded_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$data['pastRewards']): ?>
        <tr><td colspan="4" style="text-align:center;padding:1rem;color:var(--muted);">No rewards issued yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php endif; ?>
</main>

<script>
function showAdjust(uid, name) {
  document.getElementById('adjustUid').value = uid;
  document.getElementById('adjustName').textContent = 'User: ' + name + ' (ID: ' + uid + ')';
  document.getElementById('adjustModal').classList.add('show');
}
// Close modal on backdrop click
document.getElementById('adjustModal')?.addEventListener('click', function(e) {
  if (e.target === this) this.classList.remove('show');
});
</script>
</body>
</html>
