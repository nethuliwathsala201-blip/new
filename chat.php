<?php
// ============================================================
// SocialBoost Pro — chat.php
// Integrated community chat (AJAX polling)
// ============================================================
require_once __DIR__ . '/config.php';
$user = requireLogin();
$uid  = (int)$_SESSION['user_id'];

// ── AJAX: fetch messages ──────────────────────────────────
if (isset($_GET['fetch'])) {
    $since = (int)($_GET['since'] ?? 0);
    $stmt  = $pdo->prepare("
        SELECT cm.id, cm.message, cm.created_at, u.full_name, u.id as uid
        FROM chat_messages cm
        JOIN users u ON u.id = cm.user_id
        WHERE cm.is_deleted = 0 AND cm.id > ?
        ORDER BY cm.id ASC LIMIT 50
    ");
    $stmt->execute([$since]);
    header('Content-Type: application/json');
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── AJAX: send message ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
    $msg = trim($_POST['message'] ?? '');
    if (strlen($msg) > 0 && strlen($msg) <= 500) {
        $ins = $pdo->prepare("INSERT INTO chat_messages (user_id, message) VALUES (?, ?)");
        $ins->execute([$uid, htmlspecialchars($msg, ENT_QUOTES)]);
        echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId()]);
    } else {
        echo json_encode(['ok' => false]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-store,no-cache,must-revalidate">
<title>Community Chat — <?= SITE_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet?v=<?= V ?>">
<script src="https://cdn.tailwindcss.com?v=<?= V ?>"></script>
<style>
:root{--bg:#060b17;--glass:rgba(255,255,255,.04);--border:rgba(255,255,255,.07);--accent:#6c63ff;--accent2:#00d4ff;--text:#e2e8f0;--muted:#64748b;}
*{box-sizing:border-box;margin:0;padding:0;}
body{background:var(--bg);color:var(--text);font-family:'DM Sans',sans-serif;height:100vh;display:flex;flex-direction:column;}
.header{background:var(--glass);border-bottom:1px solid var(--border);padding:.85rem 1.25rem;display:flex;align-items:center;gap:1rem;backdrop-filter:blur(12px);}
.header-logo{font-family:'Syne',sans-serif;font-weight:800;font-size:1.1rem;background:linear-gradient(135deg,var(--accent),var(--accent2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;}
.online-dot{width:8px;height:8px;background:#10b981;border-radius:50%;animation:pulse-dot 2s infinite;}
@keyframes pulse-dot{0%,100%{box-shadow:0 0 0 0 rgba(16,185,129,.4)}50%{box-shadow:0 0 0 5px transparent}}
.chat-area{flex:1;overflow-y:auto;padding:1rem;display:flex;flex-direction:column;gap:.5rem;}
.msg-row{display:flex;gap:.65rem;align-items:flex-end;max-width:80%;animation:msgIn .2s ease;}
@keyframes msgIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.msg-row.mine{flex-direction:row-reverse;align-self:flex-end;}
.avatar{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.75rem;flex-shrink:0;}
.bubble{padding:.55rem .9rem;border-radius:16px;font-size:.875rem;line-height:1.5;max-width:100%;word-break:break-word;}
.bubble-other{background:rgba(255,255,255,.06);border:1px solid var(--border);border-bottom-left-radius:4px;}
.bubble-mine{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border-bottom-right-radius:4px;}
.name-tag{font-size:.68rem;color:var(--muted);margin-bottom:.2rem;font-weight:500;}
.ts{font-size:.65rem;color:var(--muted);margin-top:.2rem;text-align:right;}
.compose{background:var(--glass);border-top:1px solid var(--border);padding:.75rem 1rem;display:flex;gap:.65rem;align-items:center;backdrop-filter:blur(12px);}
.compose input{flex:1;background:rgba(255,255,255,.06);border:1px solid var(--border);border-radius:24px;padding:.55rem 1rem;color:var(--text);font-size:.9rem;outline:none;transition:border .2s;}
.compose input:focus{border-color:var(--accent);}
.send-btn{background:linear-gradient(135deg,var(--accent),#8b5cf6);color:#fff;border:none;border-radius:50%;width:40px;height:40px;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:1rem;flex-shrink:0;transition:opacity .2s,transform .15s;}
.send-btn:hover{opacity:.9;transform:scale(1.05);}
::-webkit-scrollbar{width:3px}::-webkit-scrollbar-thumb{background:var(--accent)}
.bottom-nav{display:none;background:rgba(6,11,23,.95);backdrop-filter:blur(24px);border-top:1px solid var(--border);padding:.5rem 0;}
@media(max-width:768px){.bottom-nav{display:flex;}}
.rules{font-size:.7rem;color:var(--muted);text-align:center;padding:.3rem;border-top:1px solid var(--border);}
</style>
</head>
<body>
<!-- Header -->
<div class="header">
  <a href="dashboard.php" style="color:var(--muted);text-decoration:none;font-size:1.1rem;">←</a>
  <div class="online-dot"></div>
  <div>
    <div class="header-logo">💬 Community Chat</div>
    <div style="font-size:.7rem;color:var(--muted);">SocialBoost Pro • Members Only</div>
  </div>
  <!-- Ad slot small -->
  <div style="margin-left:auto;min-width:80px;height:32px;background:rgba(255,255,255,.03);border:1px dashed rgba(255,255,255,.07);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.6rem;color:var(--muted);">AD</div>
</div>

<div class="rules">💡 Be respectful · No spam · No adult content · Violations = ban</div>

<!-- Chat Messages -->
<div class="chat-area" id="chatArea"></div>

<!-- Compose -->
<div class="compose">
  <div class="avatar"><?= strtoupper(substr($user['full_name'],0,1)) ?></div>
  <input type="text" id="msgInput" placeholder="Type a message..." maxlength="500" autocomplete="off">
  <button class="send-btn" id="sendBtn">➤</button>
</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
  <a href="dashboard.php" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🏠</span>Home</a>
  <a href="promote.php"   style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">🚀</span>Boost</a>
  <a href="wallet.php"    style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💰</span>Wallet</a>
  <a href="chat.php"      style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:var(--accent);text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">💬</span>Chat</a>
  <a href="dashboard.php?page=profile" style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.15rem;color:#94a3b8;text-decoration:none;font-size:.65rem;"><span style="font-size:1.2rem;">👤</span>Profile</a>
</nav>

<script>
const ME_ID   = <?= $uid ?>;
const ME_NAME = <?= json_encode($user['full_name']) ?>;
let lastId    = 0;
let polling   = null;

function timeAgo(dt){
  const d = new Date(dt.replace(' ','T'));
  const s = Math.floor((Date.now()-d)/1000);
  if(s<60) return 'just now';
  if(s<3600) return Math.floor(s/60)+'m ago';
  return d.toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});
}

function renderMsg(m){
  const mine = m.uid == ME_ID;
  const init  = m.full_name[0].toUpperCase();
  const div   = document.createElement('div');
  div.className = 'msg-row' + (mine?' mine':'');
  div.innerHTML = `
    <div class="avatar">${init}</div>
    <div>
      ${!mine?`<div class="name-tag">${escHtml(m.full_name)}</div>`:''}
      <div class="bubble ${mine?'bubble-mine':'bubble-other'}">${escHtml(m.message)}</div>
      <div class="ts">${timeAgo(m.created_at)}</div>
    </div>`;
  return div;
}

function escHtml(t){
  return t.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

async function fetchMsgs(){
  try{
    const r = await fetch(`chat.php?fetch=1&since=${lastId}`);
    const msgs = await r.json();
    const area = document.getElementById('chatArea');
    const atBottom = area.scrollTop + area.clientHeight >= area.scrollHeight - 30;
    msgs.forEach(m=>{
      area.appendChild(renderMsg(m));
      if(m.id > lastId) lastId = m.id;
    });
    if(atBottom || msgs.length > 0) area.scrollTop = area.scrollHeight;
  }catch(e){}
}

async function sendMsg(){
  const inp = document.getElementById('msgInput');
  const msg = inp.value.trim();
  if(!msg) return;
  inp.value = '';
  try{
    const fd = new FormData();
    fd.append('message', msg);
    await fetch('chat.php', {method:'POST', body:fd});
    await fetchMsgs();
  }catch(e){}
}

document.getElementById('sendBtn').addEventListener('click', sendMsg);
document.getElementById('msgInput').addEventListener('keydown', e=>{
  if(e.key==='Enter' && !e.shiftKey){ e.preventDefault(); sendMsg(); }
});

// Initial load + polling every 3s
fetchMsgs();
polling = setInterval(fetchMsgs, 3000);
</script>
</body>
</html>
