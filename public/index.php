<?php
require __DIR__.'/../app/bootstrap.php';
$routes = ['home'=>null, 'login'=>null, 'register'=>null, 'logout'=>'any', 'password'=>'any', 'dashboard'=>'any', 'toggle'=>'trainer', 'add'=>'trainer', 'weight'=>'client'];
$r = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'home';
if (!array_key_exists($r, $routes)) { http_response_code(404); exit('Page not found.'); }
$u = user();
if ($routes[$r] && !$u) go('login');
if ($routes[$r] && $routes[$r] !== 'any' && $u['role'] !== $routes[$r]) { http_response_code(403); exit('You do not have access to this page.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], post('csrf'))) { http_response_code(403); exit('Your form expired. Go back and reload.'); }
    try {
        if ($r === 'login') {
            $email = strtolower(substr(post('email'), 0, 190)); $ip = $_SERVER['REMOTE_ADDR'];
            $n = q('SELECT COALESCE(SUM(email=?),0) a, COUNT(*) b FROM login_attempts WHERE ip=? AND created_at > NOW() - INTERVAL 15 MINUTE', [$email,$ip])->fetch();
            if ($n['a'] >= 5 || $n['b'] >= 20) throw new InvalidArgumentException('Too many attempts. Try again in 15 minutes.');
            $x = q('SELECT id,password_hash,is_active FROM users WHERE email=?', [$email])->fetch();
            $ok = $x ? password_verify(post('password'), $x['password_hash']) : (password_hash(post('password'), PASSWORD_DEFAULT) === '');
            if (!$ok || !$x['is_active']) { q('INSERT INTO login_attempts(email,ip) VALUES(?,?)', [$email,$ip]); throw new InvalidArgumentException('Email or password is incorrect.'); }
            session_regenerate_id(true);
            $_SESSION['uid'] = $x['id']; $_SESSION['pw'] = hash('sha256', $x['password_hash']); $_SESSION['csrf'] = bin2hex(random_bytes(32));
            go('dashboard');
        }
        if ($r === 'register') { create_user(post('name'), post('email'), post('password')); go('login', 'Account created. Sign in.'); }
        if ($r === 'logout') { $_SESSION = []; session_regenerate_id(true); go('login', 'Signed out.'); }
        if ($r === 'add') { $id = create_user(post('name'), post('email'), post('password')); audit('client_created', $id); go('dashboard', 'Client added.'); }
        if ($r === 'toggle') { $id = (int)post('id'); q("UPDATE users SET is_active = 1-is_active WHERE id=? AND role='client'", [$id]); audit('client_status_changed', $id); go('dashboard', 'Status updated.'); }
        if ($r === 'password') {
            $new = post('new');
            if (!password_verify(post('current'), $u['password_hash']) || strlen($new) < 10 || strlen($new) > 72) throw new InvalidArgumentException('Check your current password. The new one needs 10 to 72 characters.');
            $h = password_hash($new, PASSWORD_DEFAULT); q('UPDATE users SET password_hash=? WHERE id=?', [$h, $u['id']]);
            session_regenerate_id(true); $_SESSION['pw'] = hash('sha256', $h); go('dashboard', 'Password changed.');
        }
        if ($r === 'weight') {
            $d = post('date'); $w = filter_var(post('weight'), FILTER_VALIDATE_FLOAT);
            $dt = DateTime::createFromFormat('!Y-m-d', $d);
            if (!$dt || $dt->format('Y-m-d') !== $d || $d > date('Y-m-d') || $w === false || $w < 20 || $w > 400) throw new InvalidArgumentException('Enter a past or current date and a weight from 20 to 400 kg.');
            q('INSERT INTO client_progress(client_id,recorded_on,weight_kg) SELECT id,?,? FROM client_profiles WHERE user_id=? ON DUPLICATE KEY UPDATE weight_kg=?', [$d,$w,$u['id'],$w]);
            go('dashboard', 'Weight saved.');
        }
    } catch (InvalidArgumentException $x) { $error = $x->getMessage(); }
}
if (in_array($r, ['logout','toggle','add','weight'], true) && !$error) go('dashboard');
function field(string $label, string $name, string $type = 'text'): string { return "<label>$label<input name=\"$name\" type=\"$type\" required".($type==='number'?' step="0.01"':'')."></label>"; }
function form(string $route, string $fields, string $button): string { return "<form method=\"post\" action=\"index.php?r=$route\">".csrf()."$fields<button>$button</button></form>"; }
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Trainer Studio</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=Manrope:wght@700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/app.css"></head><body>
<header><a href="index.php">Trainer Studio</a><nav><?php if ($u): ?><a href="index.php?r=dashboard">Dashboard</a><a href="index.php?r=password">Password</a><?= form('logout','','Sign out') ?><?php else: ?><a href="index.php?r=login">Sign in</a><a href="index.php?r=register">Join</a><?php endif ?></nav></header><main>
<?php if (!empty($_SESSION['flash'])) { echo '<p class="ok" role="status">'.e($_SESSION['flash']).'</p>'; unset($_SESSION['flash']); }
if ($error) echo '<p class="bad" role="alert">'.e($error).'</p>';
$new = field('Name','name').field('Email','email','email').field('Password (10+ characters)','password','password');
if ($r === 'home'): ?><section class="hero"><h1>Train with a plan built around you.</h1><p>Your coaching and progress in one place.</p><a class="cta" href="index.php?r=register">Create your account</a></section>
<?php elseif ($r === 'login'): echo '<h1>Sign in</h1>'.form('login', field('Email','email','email').field('Password','password','password'), 'Sign in');
elseif ($r === 'register'): echo '<h1>Create your account</h1>'.form('register', $new, 'Create account');
elseif ($r === 'password'): echo '<h1>Change password</h1>'.form('password', field('Current password','current','password').field('New password','new','password'), 'Change password');
elseif ($u && $u['role'] === 'trainer'):
    $s = q("SELECT COUNT(*) total, COALESCE(SUM(is_active),0) active FROM users WHERE role='client'")->fetch();
    $find = is_string($_GET['q'] ?? null) ? $_GET['q'] : ''; $page = max(1, min(10000, (int)($_GET['p'] ?? 1)));
    $rows = q("SELECT u.id,u.name,u.email,u.is_active,c.client_code FROM users u JOIN client_profiles c ON c.user_id=u.id WHERE u.name LIKE ? OR c.client_code LIKE ? ORDER BY u.id DESC LIMIT 20 OFFSET ".(($page-1)*20), ["%$find%","%$find%"])->fetchAll(); ?>
<h1>Your clients</h1><div class="kpis"><p><b><?= (int)$s['total'] ?></b>Total</p><p><b><?= (int)$s['active'] ?></b>Active</p><p><b><?= $s['total']-$s['active'] ?></b>Inactive</p></div>
<form class="search"><input type="hidden" name="r" value="dashboard"><input name="q" aria-label="Search by name or client ID" placeholder="Name or client ID" value="<?= e($find) ?>"><button>Search</button></form>
<div class="scroll"><table><tr><th>ID<th>Name<th>Email<th>Status</tr><?php foreach ($rows as $c): ?><tr><td><?= e($c['client_code']) ?><td><?= e($c['name']) ?><td><?= e($c['email']) ?><td><?= form('toggle', '<input type="hidden" name="id" value="'.(int)$c['id'].'">', $c['is_active'] ? 'Deactivate' : 'Activate') ?></tr><?php endforeach ?></table></div>
<?php if (!$rows) echo '<p>No clients found.</p>'; if ($page > 1) echo '<a href="?r=dashboard&amp;p='.($page-1).'&amp;q='.urlencode($find).'">Previous</a> '; if (count($rows) === 20) echo '<a href="?r=dashboard&amp;p='.($page+1).'&amp;q='.urlencode($find).'">Next</a>'; ?>
<h2>Add a client</h2><?= form('add', $new, 'Add client') ?>
<?php elseif ($u):
    $rows = q('SELECT p.recorded_on d,p.weight_kg w FROM client_progress p JOIN client_profiles c ON c.id=p.client_id WHERE c.user_id=? ORDER BY d', [$u['id']])->fetchAll(); ?>
<h1>Hello, <?= e($u['name']) ?></h1><h2>Your weight</h2>
<?php if ($rows): ?><canvas id="chart" data-points="<?= e(json_encode($rows)) ?>" aria-label="Weight over time"></canvas><div class="scroll"><table><tr><th>Date<th>kg</tr><?php foreach (array_reverse($rows) as $x) echo '<tr><td>'.e($x['d']).'<td>'.e($x['w']); ?></table></div>
<?php else: echo '<p>No entries yet. Add your first weigh-in below.</p>'; endif; echo form('weight', field('Date','date','date').field('Weight (kg)','weight','number'), 'Save weight');
endif ?></main><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script><script src="assets/app.js"></script></body></html>
