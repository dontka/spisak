<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17324d">
    <title><?= htmlspecialchars(($title ?? 'Spisak') . ' · Spisak', ENT_QUOTES, 'UTF-8') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/css/app.css" rel="stylesheet">
</head>
<body>
    <a class="skip-link" href="#main-content">Aller au contenu</a>
    <nav class="app-navbar"><div class="container-xl app-navbar-inner">
        <a class="navbar-brand" href="/"><span class="brand-mark">S</span><span class="brand-copy"><strong>Spisak</strong><small>Présences & équipes</small></span></a>
        <?php if (\App\Core\Auth::check()): ?>
            <div class="desktop-nav-actions"><a href="/dashboard">Tableau de bord</a><a href="/attendance">Mon pointage</a><?php if (\App\Core\Auth::can('attendance.manage')): ?><a href="/admin/attendance">Pointage de masse</a><a href="/admin/attendance/site-qr">QR site</a><?php endif; ?><?php if (\App\Core\Auth::can('personnel.view')): ?><a href="/admin/employees">Personnel</a><a href="/admin/referentials">Référentiels</a><?php endif; ?><?php if (\App\Core\Auth::can('users.view')): ?><a href="/admin/access">Rôles & accès</a><?php endif; ?><a class="nav-profile" href="/profile">Mon profil</a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit">Déconnexion</button></form></div>
            <details class="mobile-menu"><summary aria-label="Ouvrir le menu">☰</summary><div class="mobile-menu-panel"><div class="mobile-menu-title">Menu Spisak</div><a href="/dashboard">Tableau de bord</a><a href="/attendance">Mon pointage</a><?php if (\App\Core\Auth::can('attendance.manage')): ?><a href="/admin/attendance">Pointage de masse</a><a href="/admin/attendance/site-qr">QR site</a><?php endif; ?><?php if (\App\Core\Auth::can('personnel.view')): ?><a href="/admin/employees">Personnel</a><a href="/admin/referentials">Référentiels</a><?php endif; ?><?php if (\App\Core\Auth::can('users.view')): ?><a href="/admin/access">Rôles & accès</a><?php endif; ?><a href="/profile">Mon profil</a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit">Déconnexion</button></form></div></details>
        <?php else: ?><div class="d-flex align-items-center gap-3"><a href="/guide">Guide utilisateur</a><a class="nav-login" href="/login">Connexion</a></div><?php endif; ?>
    </div></nav>
    <?php $flashMessages = $flash ?? \App\Core\Flash::consume(); ?>
    <?php if ($flashMessages): ?><div class="toast-stack" aria-live="polite" aria-atomic="true">
        <?php foreach ($flashMessages as $message): ?>
            <?php $toastType = in_array($message['type'], ['success', 'danger', 'warning', 'info'], true) ? $message['type'] : 'info'; ?>
            <div class="app-toast app-toast-<?= $toastType ?>" data-auto-dismiss role="status">
                <span class="app-toast-icon" aria-hidden="true"><?= $toastType === 'success' ? '✓' : ($toastType === 'danger' ? '!' : ($toastType === 'warning' ? '⚠' : 'i')) ?></span>
                <div class="app-toast-message"><?= htmlspecialchars($message['message'], ENT_QUOTES, 'UTF-8') ?></div>
                <button type="button" class="app-toast-close" data-toast-close aria-label="Fermer">×</button>
            </div>
        <?php endforeach; ?>
    </div><?php endif; ?>
    <main id="main-content" class="container-xl app-main">
        <?= $content ?>
    </main>
    <footer><div class="container-xl"><span>Spisak · Présences & équipes</span><span>Socle opérationnel ONG</span></div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/assets/js/app.js"></script>
</body>
</html>
