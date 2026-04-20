<?php
// ============================================================
// SocialBoost Pro — admin/login.php
// Isolated Admin Login (separate from user auth)
// ============================================================
require_once __DIR__ . '/../config.php';

// Redirect if already logged in as admin
if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php'); exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';

    if (!$user || !$pass) {
        $error = 'Both fields are required.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
        $stmt->execute([$user]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($pass, $admin['password'])) {
            // Slow down brute force
            sleep(1);
            $error = 'Invalid credentials.';
        } else {
            $_SESSION['admin_id']   = $admin['id'];
            $_SESSION['admin_user'] = $admin['username'];
            header('Location: index.php'); exit;
        }
    }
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
<title>Admin — <?= SITE_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{--bg:#030609;--glass:rgba(255,255,255,.04);--border:rgba(255,255,255,.07);--accent:#ff4d4d;--accent2:#ff8c00;--text:#e2e8f0;--muted:#475569;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;}
.bg-grid{position:fixed;inset:0;background-image:linear-gradient(rgba(255,77,77,.03) 1px,transparent 1px),linear-gradient(90deg,rgba(255,77,77,.03) 1px,transparent 1px);background-size:40px 40px;pointer-events:none;}
.orb{position:fixed;border-radius:50%;filter:blur(100px);pointer-events:none;}
.orb1{width:500px;height:500px;background:radial-gradient(circle,rgba(255,77,77,.07),transparent 70%);top:-200px;left:-200px;animation:d1 14s infinite ease-in-out;}
.orb2{width:400px;height:400px;background:radial-gradient(circle,rgba(255,140,0,.05),transparent 70%);bottom:-150px;right:-150px;animation:d2 18s infinite ease-in-out;}
@keyframes d1{0%,100%{transform:translate(0,0)}50%{transform:translate(60px,40px)}}
@keyframes d2{0%,100%{transform:translate(0,0)}50%{transform:translate(-40px,-30px)}}
.card{background:var(--glass);backdrop-filter:blur(24px);border:1px solid var(--border);border-radius:24px;padding:2.5rem 2rem;width:100%;max-width:400px;z-index:1;}
.logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;margin-bottom:.25rem;}
.badge{background:rgba(255,77,77,.12);border:1px solid rgba(255,77,77,.25);color:#f87171;font-size:.72rem;padding:.25rem .6rem;border-radius:999px;font-weight:600;display:inline-block;}
.inp{width:100%;background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:12px;padding:.75rem 1rem;color:var(--text);font-size:.9rem;outline:none;transition:border .2s;margin-top:.3rem;}
.inp:focus{border-color:var(--accent);}
.btn{width:100%;padding:.8rem;border-radius:12px;background:linear-gradient(135deg,var(--accent),var(--accent2));color:#fff;font-weight:800;font-family:'Syne',sans-serif;font-size:.95rem;border:none;cursor:pointer;transition:opacity .2s,transform .15s;letter-spacing:.3px;margin-top:1.25rem;}
.btn:hover{opacity:.9;transform:translateY(-1px);}
.err{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);border-radius:10px;padding:.6rem 1rem;font-size:.82rem;color:#fca5a5;margin-bottom:1rem;}
label{font-size:.78rem;color:var(--muted);font-weight:500;display:block;}
.animate-in{animation:ai .4s ease both;}
@keyframes ai{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
</style>
</head>
<body>
<div class="bg-grid"></div>
<div class="orb orb1"></div>
<div class="orb orb2"></div>

<div class="card animate-in">
  <div class="text-center mb-6">
    <div class="logo">⚡ <?= SITE_NAME ?></div>
    <span class="badge">🔐 ADMIN ACCESS</span>
    <p class="text-slate-500 text-xs mt-2">Restricted area. Authorized personnel only.</p>
  </div>

  <?php if ($error): ?>
  <div class="err">⚠ <?= e($error) ?></div>
  <?php endif; ?>

  <form method="POST">
    <div class="mb-4">
      <label>Username</label>
      <input class="inp" type="text" name="username" placeholder="admin" autocomplete="username"
             value="<?= e($_POST['username'] ?? '') ?>" required>
    </div>
    <div class="mb-2">
      <label>Password</label>
      <input class="inp" type="password" name="password" placeholder="••••••••••••" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn">🔓 Access Admin Panel</button>
  </form>

  <p class="text-center text-slate-600 text-xs mt-4">
    <a href="../auth.php" style="color:#475569;text-decoration:none;">← User Login</a>
  </p>
</div>
</body>
</html>
