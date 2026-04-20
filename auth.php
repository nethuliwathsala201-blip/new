<?php
// ============================================================
// SocialBoost Pro — auth.php
// Registration & Login (Phone Number only)
// ============================================================
require_once __DIR__ . '/config.php';

// Already logged in?
if (!empty($_SESSION['user_id'])) {
    redirect('/dashboard.php');
}

$mode   = $_GET['mode'] ?? 'login';   // login | register
$errors = [];
$ok     = '';

// ── POST Handler ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode  = $_POST['mode']  ?? 'login';
    $phone = trim($_POST['phone'] ?? '');
    $pass  = $_POST['password'] ?? '';

    // Sanitise phone: keep digits and leading +
    $phone = preg_replace('/[^\d+]/', '', $phone);

    if (!$phone || strlen($phone) < 9) {
        $errors[] = 'Enter a valid phone number.';
    }
    if (strlen($pass) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    // ── REGISTER ─────────────────────────────────────────
    if ($mode === 'register' && !$errors) {
        $name = trim($_POST['full_name'] ?? '');
        $ref  = trim($_POST['referral'  ] ?? '');

        if (!$name) $errors[] = 'Full name is required.';

        if (!$errors) {
            // Check duplicate
            $s = $pdo->prepare("SELECT id FROM users WHERE phone = ?");
            $s->execute([$phone]);
            if ($s->fetch()) {
                $errors[] = 'This phone number is already registered.';
            } else {
                // Referrer lookup
                $referrerId = null;
                if ($ref) {
                    $rs = $pdo->prepare("SELECT id FROM users WHERE referral_code = ?");
                    $rs->execute([strtoupper($ref)]);
                    $referrerId = $rs->fetchColumn() ?: null;
                }
                $hash    = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
                $refCode = genReferralCode();
                // Ensure unique referral code
                while (true) {
                    $chk = $pdo->prepare("SELECT id FROM users WHERE referral_code = ?");
                    $chk->execute([$refCode]);
                    if (!$chk->fetch()) break;
                    $refCode = genReferralCode();
                }
                $ins = $pdo->prepare("INSERT INTO users (phone,password,full_name,referral_code,referred_by,status)
                                      VALUES (?,?,?,?,?,'pending')");
                $ins->execute([$phone, $hash, $name, $refCode, $referrerId]);
                redirect('/auth.php?mode=login', '✅ Account created! Wait for admin approval.', 'success');
            }
        }
    }

    // ── LOGIN ─────────────────────────────────────────────
    if ($mode === 'login' && !$errors) {
        $s = $pdo->prepare("SELECT * FROM users WHERE phone = ?");
        $s->execute([$phone]);
        $user = $s->fetch();

        if (!$user || !password_verify($pass, $user['password'])) {
            $errors[] = 'Invalid phone number or password.';
        } elseif ($user['status'] === 'pending') {
            $errors[] = 'Your account is pending admin approval.';
        } elseif ($user['status'] === 'banned') {
            $errors[] = 'Your account has been suspended.';
        } else {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user']    = $user;
            $pdo->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([$user['id']]);
            $next = $_GET['next'] ?? '/dashboard.php';
            redirect($next);
        }
    }
}
$pageTitle = $mode === 'register' ? 'Create Account' : 'Sign In';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<title><?= e($pageTitle) ?> — <?= SITE_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
  :root{--c-bg:#070b14;--c-glass:rgba(255,255,255,.04);--c-border:rgba(255,255,255,.08);--c-accent:#6c63ff;--c-accent2:#00d4ff;--c-text:#e2e8f0;}
  *{box-sizing:border-box;margin:0;padding:0;}
  body{background:var(--c-bg);font-family:'DM Sans',sans-serif;color:var(--c-text);min-height:100vh;display:flex;align-items:center;justify-content:center;overflow:hidden;}
  .bg-orb{position:fixed;border-radius:50%;filter:blur(80px);pointer-events:none;z-index:0;}
  .orb1{width:400px;height:400px;background:radial-gradient(circle,#6c63ff33,transparent 70%);top:-100px;left:-100px;animation:drift1 12s ease-in-out infinite;}
  .orb2{width:350px;height:350px;background:radial-gradient(circle,#00d4ff22,transparent 70%);bottom:-80px;right:-80px;animation:drift2 15s ease-in-out infinite;}
  @keyframes drift1{0%,100%{transform:translate(0,0)}50%{transform:translate(40px,30px)}}
  @keyframes drift2{0%,100%{transform:translate(0,0)}50%{transform:translate(-30px,-20px)}}
  .card{background:var(--c-glass);backdrop-filter:blur(24px);border:1px solid var(--c-border);border-radius:24px;padding:2.5rem 2rem;width:100%;max-width:420px;position:relative;z-index:1;box-shadow:0 8px 64px rgba(108,99,255,.12);}
  .logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.6rem;background:linear-gradient(135deg,var(--c-accent),var(--c-accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;letter-spacing:-.5px;}
  .tab-btn{flex:1;padding:.6rem;border-radius:10px;font-size:.85rem;font-weight:500;cursor:pointer;transition:all .25s;border:none;background:transparent;color:#94a3b8;}
  .tab-btn.active{background:linear-gradient(135deg,var(--c-accent),#8b5cf6);color:#fff;box-shadow:0 2px 16px rgba(108,99,255,.35);}
  .inp{width:100%;background:rgba(255,255,255,.05);border:1px solid var(--c-border);border-radius:12px;padding:.75rem 1rem;color:var(--c-text);font-size:.9rem;outline:none;transition:border .2s;}
  .inp:focus{border-color:var(--c-accent);}
  .btn-primary{width:100%;padding:.8rem;border-radius:12px;background:linear-gradient(135deg,var(--c-accent),#8b5cf6);color:#fff;font-weight:700;font-family:'Syne',sans-serif;font-size:1rem;border:none;cursor:pointer;transition:opacity .2s,transform .15s;letter-spacing:.3px;}
  .btn-primary:hover{opacity:.9;transform:translateY(-1px);}
  .err{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);border-radius:10px;padding:.65rem 1rem;font-size:.83rem;color:#fca5a5;margin-bottom:1rem;}
  label{font-size:.8rem;color:#94a3b8;display:block;margin-bottom:.35rem;font-weight:500;}
  .animate-fade-in{animation:fadeIn .4s ease}
  @keyframes fadeIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
  .grid-bg{position:fixed;inset:0;background-image:linear-gradient(rgba(108,99,255,.03) 1px,transparent 1px),linear-gradient(90deg,rgba(108,99,255,.03) 1px,transparent 1px);background-size:48px 48px;pointer-events:none;z-index:0;}
</style>
</head>
<body>
<div class="bg-orb orb1"></div>
<div class="bg-orb orb2"></div>
<div class="grid-bg"></div>

<div class="card animate-fade-in">
  <!-- Logo -->
  <div class="text-center mb-6">
    <div class="logo">⚡ <?= SITE_NAME ?></div>
    <p class="text-slate-400 text-sm mt-1">Sri Lanka's #1 Social Exchange</p>
  </div>

  <!-- Tab Switch -->
  <div class="flex gap-2 bg-white/5 rounded-xl p-1 mb-6">
    <a href="?mode=login"
       class="tab-btn <?= $mode==='login'?'active':'' ?>">Sign In</a>
    <a href="?mode=register"
       class="tab-btn <?= $mode==='register'?'active':'' ?>">Register</a>
  </div>

  <?php renderFlash(); ?>

  <?php if ($errors): ?>
  <div class="err">
    <?php foreach ($errors as $err): ?><div>⚠ <?= e($err) ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">
    <input type="hidden" name="mode" value="<?= e($mode) ?>">

    <?php if ($mode === 'register'): ?>
    <div class="mb-4">
      <label>Full Name</label>
      <input class="inp" type="text" name="full_name" placeholder="Sadisha Perera"
             value="<?= e($_POST['full_name'] ?? '') ?>" required>
    </div>
    <?php endif; ?>

    <div class="mb-4">
      <label>Phone Number</label>
      <input class="inp" type="tel" name="phone" placeholder="+94771234567"
             value="<?= e($_POST['phone'] ?? '') ?>" required>
    </div>

    <div class="mb-4">
      <label>Password</label>
      <input class="inp" type="password" name="password" placeholder="••••••••" required>
    </div>

    <?php if ($mode === 'register'): ?>
    <div class="mb-5">
      <label>Referral Code <span class="text-slate-500">(optional)</span></label>
      <input class="inp" type="text" name="referral" placeholder="XXXXXXXX"
             value="<?= e($_POST['referral'] ?? '') ?>">
    </div>
    <?php endif; ?>

    <button type="submit" class="btn-primary">
      <?= $mode === 'register' ? '🚀 Create Account' : '🔓 Sign In' ?>
    </button>
  </form>

  <?php if ($mode === 'login'): ?>
  <p class="text-center text-slate-500 text-xs mt-4">
    New here? <a href="?mode=register" class="text-indigo-400 hover:underline">Create free account</a>
  </p>
  <?php else: ?>
  <p class="text-center text-slate-500 text-xs mt-4">
    Already have an account? <a href="?mode=login" class="text-indigo-400 hover:underline">Sign in</a>
  </p>
  <?php endif; ?>
</div>
</body>
</html>
