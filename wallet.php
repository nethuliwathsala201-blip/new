<?php
// ============================================================
// SocialBoost Pro — wallet.php
// Buy Points (slip upload) & Withdraw LKR
// ============================================================
require_once __DIR__ . '/config.php';
$user = requireLogin();
$uid  = (int)$_SESSION['user_id'];

// Refresh user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$uid]); $user = $stmt->fetch();

// ── Handle Deposit (slip upload) ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'deposit') {
        $amount = (float)($_POST['amount'] ?? 0);
        if ($amount < 100) {
            redirect('wallet.php', 'Minimum deposit is Rs. 100.', 'error');
        }
        // Handle file upload
        if (empty($_FILES['slip']['tmp_name'])) {
            redirect('wallet.php', 'Please upload payment slip.', 'error');
        }
        $ext  = strtolower(pathinfo($_FILES['slip']['name'], PATHINFO_EXTENSION));
        $ok   = ['jpg','jpeg','png','webp','pdf'];
        if (!in_array($ext, $ok)) {
            redirect('wallet.php', 'Allowed: JPG, PNG, WEBP, PDF', 'error');
        }
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
        $fname = 'slip_' . $uid . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['slip']['tmp_name'], UPLOAD_DIR . $fname)) {
            redirect('wallet.php', 'Upload failed. Check permissions.', 'error');
        }
        $pts = floor($amount / PTS_TO_LKR);
        $ins = $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,slip_image,status)
                               VALUES (?,?,?,?,?,?,'pending')");
        $ins->execute([$uid, 'deposit', $amount, 'lkr', "Deposit Rs.$amount for $pts pts", $fname]);
        redirect('wallet.php', '✅ Slip submitted! Admin will verify within 24h.', 'success');
    }

    if ($action === 'withdraw') {
        $amount = (float)($_POST['withdraw_amount'] ?? 0);
        $bank   = trim($_POST['bank_name'] ?? '');
        $accNo  = trim($_POST['account_number'] ?? '');
        $accNm  = trim($_POST['account_name'] ?? '');

        if ($amount < MIN_WITHDRAW) {
            redirect('wallet.php', 'Minimum withdrawal is Rs. ' . MIN_WITHDRAW, 'error');
        }
        if ($user['balance_lkr'] < $amount) {
            redirect('wallet.php', 'Insufficient LKR balance.', 'error');
        }
        if (!$bank || !$accNo || !$accNm) {
            redirect('wallet.php', 'Please fill all bank details.', 'error');
        }

        $pdo->beginTransaction();
        try {
            // Deduct balance
            $pdo->prepare("UPDATE users SET balance_lkr = balance_lkr - ? WHERE id=?")->execute([$amount, $uid]);
            // Record withdrawal
            $ins = $pdo->prepare("INSERT INTO withdrawals (user_id,amount_lkr,bank_name,account_number,account_name)
                                   VALUES (?,?,?,?,?)");
            $ins->execute([$uid, $amount, $bank, $accNo, $accNm]);
            $wid = $pdo->lastInsertId();
            // Transaction record
            $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status)
                            VALUES (?,?,?,?,?,?)")
                ->execute([$uid, 'withdraw', $amount, 'lkr', "Withdrawal to $bank $accNo", 'pending']);
            // Referral commission
            if ($user['referred_by']) {
                $commission = round($amount * REFERRAL_PCT / 100, 2);
                $pdo->prepare("UPDATE users SET balance_lkr = balance_lkr + ? WHERE id=?")->execute([$commission, $user['referred_by']]);
                $pdo->prepare("INSERT INTO transactions (user_id,type,amount,currency,description,status)
                                VALUES (?,?,?,?,?,?)")
                    ->execute([$user['referred_by'], 'referral_commission', $commission, 'lkr',
                               "10% commission from user #{$uid} withdrawal", 'approved']);
                $pdo->prepare("INSERT INTO referral_commissions (referrer_id,referred_id,trigger_type,trigger_ref_id,commission_lkr)
                                VALUES (?,?,'withdrawal',?,?)")
                    ->execute([$user['referred_by'], $uid, $wid, $commission]);
                notify($pdo, $user['referred_by'], 'Referral Commission!',
                       "You earned Rs.$commission from your referral's withdrawal.");
            }
            $pdo->commit();
            redirect('wallet.php', '✅ Withdrawal request submitted!', 'success');
        } catch (Exception $e) {
            $pdo->rollBack();
            redirect('wallet.php', 'Transaction failed. Try again.', 'error');
        }
    }
}

// ── Fetch transaction history ─────────────────────────────
$txns = $pdo->prepare("SELECT * FROM transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 20");
$txns->execute([$uid]); $txHistory = $txns->fetchAll();

$withs = $pdo->prepare("SELECT * FROM withdrawals WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
$withs->execute([$uid]); $wHistory = $withs->fetchAll();

$ptsVal = $user['points'] * PTS_TO_LKR;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<title>Wallet — <?= SITE_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{--bg:#060b17;--glass:rgba(255,255,255,.04);--border:rgba(255,255,255,.07);--accent:#6c63ff;--accent2:#00d4ff;--text:#e2e8f0;--muted:#64748b;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;min-height:100vh;}
.page{max-width:900px;margin:0 auto;padding:1.5rem 1rem 90px;}
.back{display:inline-flex;align-items:center;gap:.4rem;color:var(--muted);text-decoration:none;font-size:.85rem;margin-bottom:1.5rem;}
.page-title{font-family:'Syne',sans-serif;font-weight:800;font-size:1.6rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:1.5rem;}
.balance-card{background:linear-gradient(135deg,rgba(108,99,255,.2),rgba(0,212,255,.1));border:1px solid rgba(108,99,255,.3);border-radius:20px;padding:1.75rem;margin-bottom:1.5rem;position:relative;overflow:hidden;}
.balance-card::before{content:'';position:absolute;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,rgba(108,99,255,.2),transparent 70%);right:-50px;top:-50px;}
.bal-label{font-size:.8rem;color:rgba(255,255,255,.6);font-weight:500;text-transform:uppercase;letter-spacing:1px;}
.bal-val{font-family:'Syne',sans-serif;font-weight:800;font-size:2rem;}
.tab-btn{padding:.6rem 1.25rem;border-radius:10px;border:1px solid var(--border);background:var(--glass);color:#94a3b8;cursor:pointer;font-size:.85rem;font-weight:500;transition:all .2s;}
.tab-btn.active{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border-color:transparent;}
.card{background:var(--glass);border:1px solid var(--border);border-radius:18px;padding:1.5rem;}
.inp{width:100%;background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:12px;padding:.75rem 1rem;color:var(--text);font-size:.9rem;outline:none;transition:border .2s;}
.inp:focus{border-color:var(--accent);}
label{font-size:.8rem;color:var(--muted);display:block;margin-bottom:.35rem;font-weight:500;}
.btn{padding:.75rem 1.5rem;border-radius:12px;font-weight:700;font-family:'Syne',sans-serif;font-size:.95rem;border:none;cursor:pointer;transition:all .2s;}
.btn-primary{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;width:100%;}
.btn-primary:hover{opacity:.9;transform:translateY(-1px);}
.status-badge{display:inline-block;padding:.2rem .55rem;border-radius:6px;font-size:.7rem;font-weight:700;text-transform:uppercase;}
.s-pending{background:rgba(245,158,11,.15);color:#fbbf24;}
.s-approved{background:rgba(16,185,129,.15);color:#34d399;}
.s-rejected{background:rgba(239,68,68,.15);color:#f87171;}
.upload-zone{border:2px dashed rgba(108,99,255,.3);border-radius:14px;padding:2rem;text-align:center;cursor:pointer;transition:all .2s;}
.upload-zone:hover{border-color:var(--accent);background:rgba(108,99,255,.05);}
.bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:rgba(6,11,23,.95);backdrop-filter:blur(24px);border-top:1px solid var(--border);z-index:200;padding:.5rem 0;}
@media(max-width:768px){.bottom-nav{display:flex!important;}}
.flash-msg{padding:.65rem 1rem;border-radius:10px;font-size:.85rem;margin-bottom:1rem;}
</style>
</head>
<body>
<div class="page">
  <a href="dashboard.php" class="back">← Back to Dashboard</a>
  <div class="page-title">💰 My Wallet</div>

  <?php renderFlash(); ?>

  <!-- Balance Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
    <div class="balance-card">
      <div class="bal-label">Points Balance</div>
      <div class="bal-val text-indigo-300"><?= number_format($user['points'],1) ?> <span style="font-size:1rem;">Pts</span></div>
      <div style="font-size:.8rem;color:rgba(255,255,255,.5);margin-top:.3rem;">≈ Rs. <?= number_format($ptsVal,2) ?></div>
    </div>
    <div class="balance-card" style="background:linear-gradient(135deg,rgba(16,185,129,.2),rgba(0,212,255,.1));border-color:rgba(16,185,129,.3);">
      <div class="bal-label">Cash Balance</div>
      <div class="bal-val text-emerald-300">Rs. <?= number_format($user['balance_lkr'],2) ?></div>
      <div style="font-size:.8rem;color:rgba(255,255,255,.5);margin-top:.3rem;">Withdrawable balance</div>
    </div>
  </div>

  <!-- Ad slot -->
  <div style="min-height:60px;background:var(--glass);border:1px dashed rgba(255,255,255,.07);border-radius:12px;display:flex;align-items:center;justify-content:center;color:var(--muted);font-size:.7rem;margin-bottom:1.5rem;"><!-- Adsterra Banner -->AD SLOT</div>

  <!-- Tabs -->
  <div class="flex gap-2 mb-5" id="tabs">
    <button class="tab-btn active" onclick="switchTab('deposit',this)">💳 Buy Points</button>
    <button class="tab-btn" onclick="switchTab('withdraw',this)">🏦 Withdraw LKR</button>
    <button class="tab-btn" onclick="switchTab('history',this)">📋 History</button>
  </div>

  <!-- DEPOSIT TAB -->
  <div id="tab-deposit">
    <div class="card">
      <h2 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1rem;margin-bottom:1.25rem;">Buy Points via Bank Transfer</h2>

      <div style="background:rgba(108,99,255,.1);border:1px solid rgba(108,99,255,.2);border-radius:12px;padding:1rem;margin-bottom:1.5rem;font-size:.85rem;">
        <div style="font-weight:600;margin-bottom:.5rem;">📱 Payment Details</div>
        <div>Bank: <strong>Commercial Bank of Ceylon</strong></div>
        <div>Account: <strong>8001234567</strong></div>
        <div>Name: <strong>SocialBoost Pro (Pvt) Ltd</strong></div>
        <div style="margin-top:.5rem;color:var(--accent2);">Rate: Rs. 100 = <?= intval(100/PTS_TO_LKR) ?> Points</div>
      </div>

      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="deposit">
        <div class="mb-4">
          <label>Amount (Rs.)</label>
          <input class="inp" type="number" name="amount" min="100" step="50" placeholder="500" required>
        </div>
        <div class="mb-4">
          <label>Upload Payment Slip</label>
          <div class="upload-zone" onclick="document.getElementById('slipFile').click()">
            <div style="font-size:2rem;">📎</div>
            <div style="font-size:.85rem;color:var(--muted);margin-top:.5rem;">Click to upload slip (JPG/PNG/PDF)</div>
            <div id="fileName" style="font-size:.75rem;color:var(--accent2);margin-top:.3rem;"></div>
          </div>
          <input type="file" id="slipFile" name="slip" accept=".jpg,.jpeg,.png,.webp,.pdf" style="display:none;" onchange="document.getElementById('fileName').textContent=this.files[0]?.name||''" required>
        </div>
        <button type="submit" class="btn btn-primary">🚀 Submit Deposit Request</button>
      </form>
    </div>
  </div>

  <!-- WITHDRAW TAB -->
  <div id="tab-withdraw" style="display:none;">
    <div class="card">
      <h2 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1rem;margin-bottom:1.25rem;">Withdraw to Bank Account</h2>
      <div style="background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.2);border-radius:12px;padding:.85rem;margin-bottom:1.25rem;font-size:.82rem;color:#fbbf24;">
        ⚠ Min withdrawal: Rs. <?= MIN_WITHDRAW ?> &nbsp;|&nbsp; Processing: 24–48h &nbsp;|&nbsp; 10% referral deducted if applicable
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="withdraw">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
          <div>
            <label>Withdraw Amount (Rs.)</label>
            <input class="inp" type="number" name="withdraw_amount" min="<?= MIN_WITHDRAW ?>" step="100"
                   placeholder="<?= MIN_WITHDRAW ?>" max="<?= $user['balance_lkr'] ?>" required>
          </div>
          <div>
            <label>Bank Name</label>
            <input class="inp" type="text" name="bank_name" placeholder="Commercial Bank" required>
          </div>
          <div>
            <label>Account Number</label>
            <input class="inp" type="text" name="account_number" placeholder="8001234567" required>
          </div>
          <div>
            <label>Account Holder Name</label>
            <input class="inp" type="text" name="account_name" placeholder="Sadisha Perera" required>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">💸 Request Withdrawal</button>
      </form>
    </div>
  </div>

  <!-- HISTORY TAB -->
  <div id="tab-history" style="display:none;">
    <div class="card">
      <h2 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1rem;margin-bottom:1.25rem;">Transaction History</h2>
      <?php if (!$txHistory): ?>
        <div style="text-align:center;color:var(--muted);padding:2rem;font-size:.9rem;">No transactions yet.</div>
      <?php endif; ?>
      <div class="flex flex-col gap-3">
      <?php foreach ($txHistory as $tx):
        $isPos = in_array($tx['type'],['deposit','earn','referral_commission','reward']);
        $clr   = $tx['status']==='pending' ? '#fbbf24' : ($isPos ? '#34d399' : '#f87171');
        $sign  = $isPos ? '+' : '-';
        $unit  = $tx['currency']==='points' ? ' Pts' : ' LKR';
      ?>
      <div style="display:flex;align-items:center;gap:1rem;padding:.85rem;background:rgba(255,255,255,.03);border:1px solid var(--border);border-radius:12px;">
        <div style="font-size:1.4rem;"><?= $isPos ? '⬆' : '⬇' ?></div>
        <div style="flex:1;min-width:0;">
          <div style="font-size:.875rem;font-weight:600;text-transform:capitalize;"><?= e(str_replace('_',' ',$tx['type'])) ?></div>
          <div style="font-size:.75rem;color:var(--muted);"><?= e($tx['description'] ?? '') ?> · <?= date('d M Y, H:i', strtotime($tx['created_at'])) ?></div>
        </div>
        <div style="text-align:right;flex-shrink:0;">
          <div style="font-family:'Syne',sans-serif;font-weight:700;color:<?= $clr ?>;"><?= $sign ?><?= number_format(abs($tx['amount']),2) ?><?= $unit ?></div>
          <span class="status-badge s-<?= $tx['status'] ?>"><?= $tx['status'] ?></span>
        </div>
      </div>
      <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Bottom Nav -->
<nav class="bottom-nav" style="display:none;">
  <a href="dashboard.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🏠</span>Home</a>
  <a href="promote.php"   style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🚀</span>Boost</a>
  <a href="wallet.php"    style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:var(--accent);text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💰</span>Wallet</a>
  <a href="chat.php"      style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💬</span>Chat</a>
  <a href="dashboard.php?page=profile" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">👤</span>Profile</a>
</nav>

<script>
function switchTab(id, btn){
  ['deposit','withdraw','history'].forEach(t=>{
    document.getElementById('tab-'+t).style.display = t===id ? 'block':'none';
  });
  document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
}
// Auto-open withdraw tab if in URL
if(location.hash==='#withdraw') switchTab('withdraw',document.querySelectorAll('.tab-btn')[1]);
// Show bottom nav on mobile

</script>
</body>
</html>
