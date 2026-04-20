<?php
// ============================================================
// SocialBoost Pro — promote.php
// Social Boost Campaigns & Task Completion
// ============================================================
require_once __DIR__ . '/config.php';
$user = requireLogin();
$uid  = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$uid]); $user = $stmt->fetch();

// ── Handle Create Promotion ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_promo') {
    $platform = $_POST['platform']  ?? '';
    $type     = $_POST['task_type'] ?? '';
    $url      = trim($_POST['target_url'] ?? '');
    $count    = (int)($_POST['target_count'] ?? 0);
    $hard     = $_POST['hardness']  ?? 'easy';
    $title    = trim($_POST['title'] ?? '');

    $costMap  = ['easy' => PROMO_EASY, 'medium' => PROMO_MEDIUM, 'hard' => PROMO_HARD];
    $ptCost   = ($costMap[$hard] ?? PROMO_EASY) * $count;

    $platforms = ['youtube','instagram','tiktok','facebook','twitter','other'];
    $types     = ['like','follow','subscribe','comment','share','view'];

    if (!in_array($platform, $platforms) || !in_array($type, $types)) {
        redirect('promote.php', 'Invalid platform or task type.', 'error');
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        redirect('promote.php', 'Invalid URL.', 'error');
    }
    if ($count < 10 || $count > 10000) {
        redirect('promote.php', 'Target count must be 10–10,000.', 'error');
    }
    if ($user['points'] < $ptCost) {
        redirect('promote.php', "Not enough points. Need $ptCost Pts.", 'error');
    }

    $pdo->beginTransaction();
    try {
        // Deduct points
        $pdo->prepare("UPDATE users SET points = points - ? WHERE id=?")->execute([$ptCost, $uid]);
        // Record spend
        $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status)
                        VALUES (?,?,-?,?,'Promotion: $title','approved')")
            ->execute([$uid, 'spend', $ptCost, 'points']);
        // Create task
        $ptReward = ['easy'=>PTS_EASY,'medium'=>PTS_MEDIUM,'hard'=>PTS_HARD][$hard] ?? PTS_EASY;
        $pdo->prepare("INSERT INTO tasks (title,description,platform,task_type,hardness,points_reward,task_url,target_count,owner_id)
                        VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$title, "Complete this $type on $platform", $platform, $type, $hard, $ptReward, $url, $count, $uid]);
        $tid = $pdo->lastInsertId();
        // Also log promotion
        $pdo->prepare("INSERT INTO promotions (user_id,platform,task_type,target_url,target_count,points_spent,hardness)
                        VALUES (?,?,?,?,?,?,?)")
            ->execute([$uid, $platform, $type, $url, $count, $ptCost, $hard]);
        // Referral commission (10% of spend)
        if ($user['referred_by']) {
            $commission = round($ptCost * REFERRAL_PCT / 100, 2);
            // Award in points
            $pdo->prepare("UPDATE users SET points = points + ? WHERE id=?")->execute([$commission, $user['referred_by']]);
            $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status)
                            VALUES (?,?,?,?,'Referral commission from promo','approved')")
                ->execute([$user['referred_by'], 'referral_commission', $commission, 'points']);
            $pdo->prepare("INSERT INTO referral_commissions (referrer_id,referred_id,trigger_type,trigger_ref_id,commission_lkr)
                                VALUES (?,?,'promotion',?,?)")
                ->execute([$user['referred_by'], $uid, $pdo->lastInsertId(), $commission]);
            notify($pdo, $user['referred_by'], 'Commission Earned!', "You earned $commission pts from referral's promotion.");
        }
        $pdo->commit();
        redirect('promote.php', "✅ Campaign created! Spending $ptCost pts.", 'success');
    } catch (Exception $e) {
        $pdo->rollBack();
        redirect('promote.php', 'Failed to create campaign.', 'error');
    }
}

// ── Handle Task Completion ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'complete_task') {
    $tid = (int)($_POST['task_id'] ?? 0);
    // Check not own task
    $task = $pdo->prepare("SELECT * FROM tasks WHERE id=? AND status='active'");
    $task->execute([$tid]); $task = $task->fetch();
    if (!$task || $task['owner_id'] == $uid) {
        redirect('promote.php', 'Invalid task.', 'error');
    }
    // Check not already done
    $done = $pdo->prepare("SELECT id FROM task_completions WHERE task_id=? AND user_id=?");
    $done->execute([$tid, $uid]);
    if ($done->fetch()) {
        redirect('promote.php', 'You already completed this task.', 'error');
    }
    // Award points
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO task_completions (task_id,user_id,points_earned,status)
                        VALUES (?,?,?,'approved')")->execute([$tid, $uid, $task['points_reward']]);
        $pdo->prepare("UPDATE users SET points = points + ? WHERE id=?")->execute([$task['points_reward'], $uid]);
        $pdo->prepare("UPDATE tasks SET done_count = done_count + 1 WHERE id=?")->execute([$tid]);
        // Complete if target reached
        $pdo->prepare("UPDATE tasks SET status='completed' WHERE id=? AND done_count >= target_count")->execute([$tid]);
        $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status)
                        VALUES (?,?,?,?,'Task completed: ".addslashes($task['title'])."','approved')")
            ->execute([$uid, 'earn', $task['points_reward'], 'points']);
        $pdo->commit();
        redirect('promote.php', "✅ +{$task['points_reward']} pts earned!", 'success');
    } catch (Exception $e) {
        $pdo->rollBack();
        redirect('promote.php', 'Error. Try again.', 'error');
    }
}

// ── Data Fetching ─────────────────────────────────────────
$page  = max(1, (int)($_GET['p'] ?? 1));
$limit = 12;
$off   = ($page - 1) * $limit;
$validPlatforms = ['youtube','instagram','tiktok','facebook','twitter','other'];
$plat  = in_array($_GET['platform'] ?? '', $validPlatforms) ? $_GET['platform'] : '';
$whereArgs = [$uid];
$whereClause = '';
if ($plat) { $whereClause = 'AND t.platform = ?'; $whereArgs[] = $plat; }

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks t WHERE t.status='active' AND t.owner_id != ? $whereClause");
$countStmt->execute([$uid] + ($plat ? [2 => $plat] : []));
// simpler:
$countArgs = $plat ? [$uid, $plat] : [$uid];
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks t WHERE t.status='active' AND t.owner_id != ? " . ($plat ? "AND t.platform=?" : ""));
$countStmt->execute($countArgs);
$total = $countStmt->fetchColumn();

$taskArgs = $plat ? [$uid, $plat, $limit, $off] : [$uid, $limit, $off];
$tasks = $pdo->prepare("
    SELECT t.*, u.full_name as poster
    FROM tasks t JOIN users u ON u.id=t.owner_id
    WHERE t.status='active' AND t.owner_id != ? " . ($plat ? "AND t.platform=? " : "") . "
    ORDER BY t.created_at DESC LIMIT ? OFFSET ?
");
$tasks->execute($taskArgs); $taskList = $tasks->fetchAll();

// User's own campaigns
$myPromos = $pdo->prepare("SELECT p.*,t.done_count FROM promotions p
    LEFT JOIN tasks t ON t.owner_id=p.user_id AND t.task_url=p.target_url
    WHERE p.user_id=? ORDER BY p.created_at DESC LIMIT 10");
$myPromos->execute([$uid]); $myPromotions = $myPromos->fetchAll();

// Already-done task IDs
$doneIds = $pdo->prepare("SELECT task_id FROM task_completions WHERE user_id=?");
$doneIds->execute([$uid]); $doneSet = array_column($doneIds->fetchAll(), 'task_id');

$costMap = ['easy' => PROMO_EASY, 'medium' => PROMO_MEDIUM, 'hard' => PROMO_HARD];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<title>Boost — <?= SITE_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{--bg:#060b17;--glass:rgba(255,255,255,.04);--border:rgba(255,255,255,.07);--accent:#6c63ff;--accent2:#00d4ff;--text:#e2e8f0;--muted:#64748b;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;min-height:100vh;}
.page{max-width:1100px;margin:0 auto;padding:1.5rem 1rem 90px;}
.back{display:inline-flex;align-items:center;gap:.4rem;color:var(--muted);text-decoration:none;font-size:.85rem;margin-bottom:1.5rem;}
.page-title{font-family:'Syne',sans-serif;font-weight:800;font-size:1.6rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:1.5rem;}
.card{background:var(--glass);border:1px solid var(--border);border-radius:18px;padding:1.5rem;}
.tab-btn{padding:.55rem 1.1rem;border-radius:10px;border:1px solid var(--border);background:var(--glass);color:#94a3b8;cursor:pointer;font-size:.82rem;font-weight:500;transition:all .2s;}
.tab-btn.active{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border-color:transparent;}
.inp{width:100%;background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:12px;padding:.7rem 1rem;color:var(--text);font-size:.875rem;outline:none;transition:border .2s;}
.inp:focus{border-color:var(--accent);}
select.inp option{background:#0f1629;color:var(--text);}
label{font-size:.78rem;color:var(--muted);display:block;margin-bottom:.3rem;font-weight:500;}
.btn-primary{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border:none;padding:.7rem 1.5rem;border-radius:12px;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;transition:all .2s;width:100%;}
.btn-primary:hover{opacity:.9;transform:translateY(-1px);}
.task-card{background:var(--glass);border:1px solid var(--border);border-radius:14px;padding:1.1rem;transition:all .2s;}
.task-card:hover{border-color:rgba(108,99,255,.4);background:rgba(108,99,255,.06);}
.badge{display:inline-block;padding:.18rem .5rem;border-radius:5px;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.3px;}
.prog-bar{height:3px;background:rgba(255,255,255,.07);border-radius:4px;overflow:hidden;margin:.4rem 0;}
.prog-fill{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:4px;}
.pts-chip{font-family:'Syne',sans-serif;font-weight:700;font-size:.9rem;}
.filter-chip{padding:.3rem .75rem;border-radius:999px;border:1px solid var(--border);background:var(--glass);color:#94a3b8;cursor:pointer;font-size:.78rem;text-decoration:none;transition:all .2s;}
.filter-chip.active,.filter-chip:hover{background:rgba(108,99,255,.15);border-color:rgba(108,99,255,.4);color:var(--accent);}
.cost-preview{background:rgba(108,99,255,.1);border:1px solid rgba(108,99,255,.2);border-radius:10px;padding:.75rem;font-size:.85rem;margin-top:.5rem;}
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:rgba(6,11,23,.95);backdrop-filter:blur(24px);border-top:1px solid var(--border);z-index:200;padding:.5rem 0;}
@media(max-width:768px){.bottom-nav{display:flex!important;}}
</style>
</head>
<body>
<div class="page">
  <a href="dashboard.php" class="back">← Dashboard</a>
  <div class="page-title">🚀 Boost & Tasks</div>
  <?php renderFlash(); ?>

  <!-- Points balance -->
  <div style="background:linear-gradient(135deg,rgba(108,99,255,.15),rgba(0,212,255,.08));border:1px solid rgba(108,99,255,.25);border-radius:14px;padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem;">
    <div style="font-size:1.5rem;">⭐</div>
    <div>
      <div style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.3rem;color:#a78bfa;"><?= number_format($user['points'],1) ?> Pts</div>
      <div style="font-size:.75rem;color:var(--muted);">Your current balance · Rs.<?= number_format($user['points']*PTS_TO_LKR,2) ?> equivalent</div>
    </div>
    <a href="wallet.php" style="margin-left:auto;background:var(--accent);color:#fff;text-decoration:none;padding:.4rem .9rem;border-radius:8px;font-size:.8rem;font-weight:700;">+ Buy Pts</a>
  </div>

  <!-- Tabs -->
  <div class="flex gap-2 mb-5" id="mainTabs">
    <button class="tab-btn active" onclick="switchMain('tasks',this)">🎮 Do Tasks</button>
    <button class="tab-btn" onclick="switchMain('promote',this)">📢 My Campaigns</button>
    <button class="tab-btn" onclick="switchMain('create',this)">➕ Create Campaign</button>
  </div>

  <!-- ── DO TASKS ────────────────────────────────────────── -->
  <div id="sec-tasks">
    <!-- Platform Filters -->
    <div class="flex flex-wrap gap-2 mb-4">
      <a href="promote.php" class="filter-chip <?= !$plat?'active':'' ?>">All</a>
      <?php foreach(['youtube','instagram','tiktok','facebook','twitter','other'] as $p): ?>
      <a href="promote.php?platform=<?= $p ?>" class="filter-chip <?= $plat===$p?'active':'' ?>"><?= ucfirst($p) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php if (!$taskList): ?>
      <div class="card sm:col-span-2 lg:col-span-3 text-center text-slate-400 py-8">No tasks available right now. Come back later!</div>
    <?php endif; ?>
    <?php foreach ($taskList as $t):
      $done = in_array($t['id'], $doneSet);
      $pct  = $t['target_count'] ? min(100, round($t['done_count']/$t['target_count']*100)) : 0;
      $platClr = ['youtube'=>'#ff2222','instagram'=>'#e1306c','tiktok'=>'#69c9d0','facebook'=>'#1877f2','twitter'=>'#1da1f2','other'=>'#6c63ff'][$t['platform']] ?? '#6c63ff';
      $hardClr = ['easy'=>'#10b981','medium'=>'#f59e0b','hard'=>'#ef4444'][$t['hardness']] ?? '#10b981';
    ?>
    <div class="task-card">
      <div class="flex items-center gap-2 mb-2">
        <span class="badge" style="background:<?= $platClr ?>22;color:<?= $platClr ?>;"><?= e($t['platform']) ?></span>
        <span class="badge" style="background:<?= $hardClr ?>22;color:<?= $hardClr ?>;"><?= e($t['hardness']) ?></span>
        <span class="pts-chip" style="margin-left:auto;color:<?= $hardClr ?>">+<?= $t['points_reward'] ?> Pts</span>
      </div>
      <div style="font-size:.875rem;font-weight:600;margin-bottom:.3rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($t['title']) ?></div>
      <div style="font-size:.75rem;color:var(--muted);margin-bottom:.5rem;text-transform:capitalize;">📌 <?= e($t['task_type']) ?> task</div>
      <div class="prog-bar"><div class="prog-fill" style="width:<?= $pct ?>%"></div></div>
      <div style="font-size:.7rem;color:var(--muted);margin-bottom:.75rem;"><?= $t['done_count'] ?>/<?= $t['target_count'] ?> done (<?= $pct ?>%)</div>
      <?php if ($done): ?>
        <div style="text-align:center;font-size:.8rem;color:#10b981;font-weight:600;">✅ Completed</div>
      <?php else: ?>
        <div class="flex gap-2">
          <a href="<?= e($t['task_url']) ?>" target="_blank" rel="noopener"
             style="flex:1;background:rgba(255,255,255,.06);border:1px solid var(--border);border-radius:8px;padding:.45rem;text-align:center;font-size:.78rem;color:var(--text);text-decoration:none;font-weight:500;">🔗 Open</a>
          <form method="POST" style="flex:1;">
            <input type="hidden" name="action" value="complete_task">
            <input type="hidden" name="task_id" value="<?= $t['id'] ?>">
            <button type="submit" style="width:100%;background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border:none;border-radius:8px;padding:.45rem;font-size:.78rem;font-weight:700;cursor:pointer;">✓ Done</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($total > $limit): $pages = ceil($total/$limit); ?>
    <div class="flex justify-center gap-2 mt-6">
      <?php for($i=1;$i<=$pages;$i++): ?>
      <a href="?p=<?= $i ?>&platform=<?= urlencode($plat) ?>"
         style="padding:.4rem .8rem;border-radius:8px;border:1px solid var(--border);<?= $i==$page?'background:var(--accent);color:#fff':'background:var(--glass);color:var(--muted)' ?>;text-decoration:none;font-size:.82rem;"><?= $i ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── MY CAMPAIGNS ────────────────────────────────────── -->
  <div id="sec-promote" style="display:none;">
    <?php if (!$myPromotions): ?>
      <div class="card text-center text-slate-400 py-8">You haven't created any campaigns yet.</div>
    <?php else: ?>
    <div class="flex flex-col gap-4">
    <?php foreach ($myPromotions as $pr):
      $platClr = ['youtube'=>'#ff2222','instagram'=>'#e1306c','tiktok'=>'#69c9d0','facebook'=>'#1877f2','twitter'=>'#1da1f2','other'=>'#6c63ff'][$pr['platform']] ?? '#6c63ff';
      $pct = $pr['target_count'] ? min(100, round(($pr['done_count']??0)/$pr['target_count']*100)):0;
    ?>
    <div class="card" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;">
      <span class="badge" style="background:<?= $platClr ?>22;color:<?= $platClr ?>;"><?= e($pr['platform']) ?></span>
      <div style="flex:1;min-width:160px;">
        <div style="font-size:.875rem;font-weight:600;text-transform:capitalize;"><?= e($pr['task_type']) ?> campaign</div>
        <div class="prog-bar" style="margin-top:.4rem;"><div class="prog-fill" style="width:<?= $pct ?>%"></div></div>
        <div style="font-size:.7rem;color:var(--muted);"><?= $pr['done_count']??0 ?>/<?= $pr['target_count'] ?> · <?= $pct ?>%</div>
      </div>
      <div style="text-align:right;">
        <div style="font-family:'Syne',sans-serif;font-weight:700;color:#f87171;font-size:.9rem;">-<?= $pr['points_spent'] ?> Pts</div>
        <span class="badge" style="background:rgba(16,185,129,.12);color:#34d399;"><?= e($pr['status']) ?></span>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── CREATE CAMPAIGN ─────────────────────────────────── -->
  <div id="sec-create" style="display:none;">
    <div class="card" style="max-width:600px;">
      <h2 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1rem;margin-bottom:1.25rem;">📢 Create Boost Campaign</h2>
      <form method="POST" id="createForm">
        <input type="hidden" name="action" value="create_promo">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
          <div>
            <label>Campaign Title</label>
            <input class="inp" type="text" name="title" placeholder="Get 100 YouTube Likes" required>
          </div>
          <div>
            <label>Platform</label>
            <select class="inp" name="platform" required>
              <option value="">— Select —</option>
              <option value="youtube">YouTube</option>
              <option value="instagram">Instagram</option>
              <option value="tiktok">TikTok</option>
              <option value="facebook">Facebook</option>
              <option value="twitter">Twitter/X</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div>
            <label>Task Type</label>
            <select class="inp" name="task_type" required>
              <option value="">— Select —</option>
              <option value="like">Like</option>
              <option value="follow">Follow</option>
              <option value="subscribe">Subscribe</option>
              <option value="comment">Comment</option>
              <option value="share">Share</option>
              <option value="view">View</option>
            </select>
          </div>
          <div>
            <label>Difficulty / Reward</label>
            <select class="inp" name="hardness" id="hardnessSelect" onchange="calcCost()" required>
              <option value="easy">Easy — <?= PTS_EASY ?> pts earned (Cost: <?= PROMO_EASY ?>/unit)</option>
              <option value="medium">Medium — <?= PTS_MEDIUM ?> pts earned (Cost: <?= PROMO_MEDIUM ?>/unit)</option>
              <option value="hard">Hard — <?= PTS_HARD ?> pts earned (Cost: <?= PROMO_HARD ?>/unit)</option>
            </select>
          </div>
          <div>
            <label>Target Count</label>
            <input class="inp" type="number" name="target_count" id="targetCount" min="10" max="10000" value="50" onchange="calcCost()" required>
          </div>
          <div>
            <label>Content URL</label>
            <input class="inp" type="url" name="target_url" placeholder="https://youtube.com/watch?v=..." required>
          </div>
        </div>
        <div class="cost-preview" id="costPreview">
          <strong>Estimated Cost:</strong> <span id="costVal">?</span> Pts
          &nbsp;&nbsp;|&nbsp;&nbsp; Your Balance: <?= number_format($user['points'],1) ?> Pts
        </div>
        <button type="submit" class="btn-primary" style="margin-top:1rem;">🚀 Launch Campaign</button>
      </form>
    </div>
  </div>
</div>

<nav class="bottom-nav" style="display:none;">
  <a href="dashboard.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🏠</span>Home</a>
  <a href="promote.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:var(--accent);text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🚀</span>Boost</a>
  <a href="wallet.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💰</span>Wallet</a>
  <a href="chat.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💬</span>Chat</a>
  <a href="dashboard.php?page=profile" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">👤</span>Profile</a>
</nav>

<script>
const costs = {easy:<?= PROMO_EASY ?>,medium:<?= PROMO_MEDIUM ?>,hard:<?= PROMO_HARD ?>};
function calcCost(){
  const h = document.getElementById('hardnessSelect').value;
  const n = parseInt(document.getElementById('targetCount').value)||0;
  const c = (costs[h]||<?= PROMO_EASY ?>)*n;
  document.getElementById('costVal').textContent = c.toLocaleString();
  document.getElementById('costPreview').style.borderColor = c > <?= $user['points'] ?> ? 'rgba(239,68,68,.4)' : 'rgba(108,99,255,.2)';
}
calcCost();
function switchMain(id, btn){
  ['tasks','promote','create'].forEach(s=>{document.getElementById('sec-'+s).style.display=s===id?'block':'none'});
  document.querySelectorAll('#mainTabs .tab-btn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
}
// Auto-open create if URL hash
if(location.hash==='#create') switchMain('create',document.querySelectorAll('#mainTabs .tab-btn')[2]);

</script>
</body>
</html>
