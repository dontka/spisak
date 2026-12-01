<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17324d">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Spisak">
    <title><?= htmlspecialchars(($title ?? 'Spisak') . ' · Spisak', ENT_QUOTES, 'UTF-8') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/css/app.css" rel="stylesheet">
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/assets/images/pwa-icon-192.png">
</head>
<?php $isAuthenticated = \App\Core\Auth::check(); ?>
<body class="<?= $isAuthenticated ? 'app-body app-authenticated' : 'app-body' ?>">
    <a class="skip-link" href="#main-content">Aller au contenu</a>
    <nav class="app-navbar"><div class="container-xl app-navbar-inner">
        <a class="navbar-brand" href="/" aria-label="Spisak ERP, accueil"><img class="brand-logo" src="/assets/images/logo.png" alt="Spisak ERP"></a>
        <?php if (\App\Core\Auth::check()): ?>
            <div class="app-topbar-context"><span>Plateforme humanitaire</span><strong><?= htmlspecialchars($title ?? 'Espace de travail', ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="app-topbar-actions"><button class="app-sidebar-toggle" type="button" data-sidebar-toggle aria-expanded="true" aria-controls="app-sidebar" title="Masquer le menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span>Masquer le menu</span></button><span class="app-topbar-user"><span class="app-topbar-avatar" aria-hidden="true"><?php if (!empty(\App\Core\Auth::user()['photo_path'])): ?><img src="/profile/photo" alt=""><?php else: ?><?= htmlspecialchars(strtoupper(substr((string) (\App\Core\Auth::user()['full_name'] ?? 'U'), 0, 1)), ENT_QUOTES, 'UTF-8') ?><?php endif; ?></span><span><?= htmlspecialchars((string) (\App\Core\Auth::user()['full_name'] ?? 'Utilisateur'), ENT_QUOTES, 'UTF-8') ?></span></span><a href="/profile">Mon profil</a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit">Déconnexion</button></form></div>
            <div class="desktop-nav-actions"><a href="/dashboard">Tableau de bord</a><a href="/attendance">Mon pointage</a><?php if (\App\Core\Auth::can('attendance.manage')): ?><a href="/admin/attendance">Pointage de masse</a><a href="/admin/attendance/site-qr">QR site</a><?php endif; ?><?php if (\App\Core\Auth::can('personnel.view')): ?><a href="/admin/employees">Personnel</a><a href="/admin/referentials">Référentiels</a><?php endif; ?><?php if (\App\Core\Auth::can('users.view')): ?><a href="/admin/access">Rôles & accès</a><?php endif; ?><?php if (\App\Core\Auth::can('reports.view')): ?><a href="/admin/reports">Rapports</a><?php endif; ?><a class="nav-profile" href="/profile">Mon profil</a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit">Déconnexion</button></form></div>
            <details class="mobile-menu"><summary aria-label="Ouvrir le menu">☰</summary><div class="mobile-menu-panel"><div class="mobile-menu-title">Menu Spisak</div><a href="/dashboard">Tableau de bord</a><a href="/attendance">Mon pointage</a><?php if (\App\Core\Auth::can('attendance.manage')): ?><a href="/admin/attendance">Pointage de masse</a><a href="/admin/attendance/site-qr">QR site</a><?php endif; ?><?php if (\App\Core\Auth::can('personnel.view')): ?><a href="/admin/employees">Personnel</a><a href="/admin/referentials">Référentiels</a><?php endif; ?><?php if (\App\Core\Auth::can('users.view')): ?><a href="/admin/access">Rôles & accès</a><?php endif; ?><?php if (\App\Core\Auth::can('reports.view')): ?><a href="/admin/reports">Rapports</a><?php endif; ?><a href="/profile">Mon profil</a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit">Déconnexion</button></form></div></details>
        <?php else: ?><div class="d-flex align-items-center gap-3"><a class="nav-login" href="/login">Connexion</a></div><?php endif; ?>
    </div></nav>
    <?php if ($isAuthenticated): ?>
        <div class="app-shell">
            <aside id="app-sidebar" class="app-sidebar" aria-label="Navigation principale">
                <div class="app-sidebar-label">Espace de travail</div>
                <nav class="app-sidebar-nav">
                    <a data-app-nav href="/dashboard"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span><span>Tableau de bord</span></a>
                    <a data-app-nav href="/attendance"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/></svg></span><span>Mon pointage</span></a>
                    <?php if (\App\Core\Auth::can('attendance.manage')): ?><div class="app-sidebar-label">Opérations</div><a data-app-nav href="/admin/attendance"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span><span>Pointage de masse</span></a><a data-app-nav href="/admin/attendance/site-qr"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v2h-2zM18 18h2v2h-2z"/></svg></span><span>QR du site</span></a><?php endif; ?>
                    <?php if (\App\Core\Auth::can('personnel.view')): ?><div class="app-sidebar-label">Ressources</div><a data-app-nav href="/admin/employees"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.2"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><span>Personnel</span></a><a data-app-nav href="/admin/referentials"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16M4 12h16M4 19h16"/><circle cx="8" cy="5" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="10" cy="19" r="1.5"/></svg></span><span>Référentiels</span></a><?php endif; ?>
                    <?php if (\App\Core\Auth::can('users.view')): ?><div class="app-sidebar-label">Administration</div><a data-app-nav href="/admin/access"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 20 7v5c0 4.5-3.1 7.5-8 9-4.9-1.5-8-4.5-8-9V7z"/><path d="m9 12 2 2 4-4"/></svg></span><span>Rôles & accès</span></a><a data-app-nav href="/admin/users"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3.5 20a5.5 5.5 0 0 1 11 0M17 7v6M14 10h6"/></svg></span><span>Utilisateurs</span></a><?php endif; ?>
                    <?php if (\App\Core\Auth::can('reports.view')): ?><a data-app-nav href="/admin/reports"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg></span><span>Rapports</span></a><?php endif; ?>
                </nav>
                <div class="app-sidebar-footer"><a data-app-nav href="/profile"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.2"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><span>Mon profil</span></a><form method="post" action="/logout"><?= \App\Core\Csrf::field() ?><button type="submit"><span class="app-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 5H5v14h5M14 8l4 4-4 4M9 12h9"/></svg></span><span>Déconnexion</span></button></form></div>
            </aside>
            <div class="app-workspace">
    <?php endif; ?>
    <?php $flashMessages = $flash ?? \App\Core\Flash::consume(); ?>
    <div class="pwa-install-banner" data-pwa-install><span><strong>Installer Spisak</strong><small data-pwa-install-help>Accès rapide et pointage terrain, même avec une connexion instable.</small></span><button type="button" class="btn btn-primary btn-sm" data-pwa-install-button>Installer</button><button type="button" class="pwa-install-close" data-pwa-install-close aria-label="Fermer">×</button></div>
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
    <main id="main-content" class="container-xl app-main<?= ($title ?? '') === 'Accueil' ? ' landing-main' : '' ?><?= ($title ?? '') === 'Tableau de bord' ? ' dashboard-main' : '' ?>">
        <?= $content ?>
    </main>
    <footer class="app-footer">
        <div class="container-xl">
            <div class="footer-primary">
                <div class="footer-identity">
                    <a class="footer-brand" href="/" aria-label="Spisak ERP, accueil"><img class="footer-logo" src="/assets/images/logo.png" alt="Spisak ERP"></a>
                    <p>Un socle de confiance pour organiser les équipes et soutenir les opérations humanitaires.</p>
                </div>
                <div class="footer-links">
                    <span class="footer-label">Accès rapide</span>
                    <?php if (\App\Core\Auth::can('guide.view')): ?><a href="/guide">Guide utilisateur</a><?php endif; ?>
                    <a href="/login">Connexion</a>
                </div>
                <div class="footer-status">
                    <span class="footer-label">Engagement</span>
                    <span><i aria-hidden="true"></i> Système opérationnel</span>
                    <small>Données accessibles selon votre profil.</small>
                </div>
            </div>
            <div class="footer-bottom"><span>&copy; <?= date('Y') ?> Spisak</span><span>Gestion responsable · Traçabilité · Terrain</span></div>
        </div>
    </footer>
    <?php if ($isAuthenticated): ?>
            </div>
        </div>
        <nav class="mobile-bottom-nav" aria-label="Navigation mobile">
            <a data-app-nav href="/dashboard"><span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span><small>Accueil</small></a>
            <a data-app-nav href="/attendance"><span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/></svg></span><small>Pointage</small></a>
            <?php if (\App\Core\Auth::can('personnel.view')): ?><a data-app-nav href="/admin/employees"><span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.2"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><small>Personnel</small></a><?php elseif (\App\Core\Auth::can('reports.view')): ?><a data-app-nav href="/admin/reports"><span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg></span><small>Rapports</small></a><?php endif; ?>
            <a data-app-nav href="/profile"><span aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.2"/><path d="M5 20a7 7 0 0 1 14 0"/></svg></span><small>Profil</small></a>
        </nav>
    <?php endif; ?>
    <script>
        (function () {
            var modern = false;
            try {
                new Function('return (async function(){ var value = ({key: 1})?.key; return {...{value: value}}; });');
                modern = true;
            } catch (error) {}
            window.spisakModernBrowser = modern;
            if (modern) document.write('<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"><\/script>');
            document.write('<script src="' + (modern ? '/assets/js/app.js' : '/assets/js/app-legacy.js') + '"><\/script>');
        }());
    </script>
</body>
</html>
