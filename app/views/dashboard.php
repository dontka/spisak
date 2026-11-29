<?php
$metrics = $metrics ?? [];
$filters = $filters ?? ['office_id' => 0, 'department_id' => 0, 'project_id' => 0];
$period = $period ?? '7';
$specificDate = $specificDate ?? '';
$analysisDate = $analysisDate ?? date('Y-m-d');
$statusLabels = [
    'present' => 'Présent',
    'late' => 'En retard',
    'absent' => 'Absent',
    'leave' => 'En congé',
    'mission' => 'En mission',
];
$esc = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="dashboard-header page-heading">
    <div>
        <div class="eyebrow mb-2"><?= $esc($roleLabel ?? 'Vue d’ensemble') ?></div>
        <h1 class="h2 mb-1">Bonjour, <?= $esc($user['full_name'] ?? 'équipe') ?></h1>
        <p class="text-muted mb-0">Voici la situation opérationnelle de votre périmètre à la date analysée.</p>
    </div>
    <div class="dashboard-date"><span>Date analysée</span><strong><?= $esc(date('d/m/Y', strtotime($analysisDate))) ?></strong></div>
</div>

<section class="dashboard-filters dashboard-filter-card card mb-4" aria-labelledby="dashboard-filters-title">
    <div class="card-body p-3 p-lg-4">
        <div class="dashboard-filter-head d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div><h2 id="dashboard-filters-title" class="h6 mb-1">Périmètre d’analyse</h2><p class="small text-muted mb-0">Filtrez les indicateurs et graphiques du tableau de bord.</p></div>
            <span class="dashboard-period-label">Du <?= $esc(date('d/m', strtotime($startDate))) ?> au <?= $esc(date('d/m/Y', strtotime($endDate))) ?></span>
        </div>
        <form class="dashboard-filter-form row g-2 align-items-end" method="get" action="/dashboard">
            <div class="col-6 col-lg-2"><label class="form-label" for="dashboard-period">Période</label><select class="form-select" id="dashboard-period" name="period"><option value="7" <?= $period === '7' ? 'selected' : '' ?>>7 derniers jours</option><option value="30" <?= $period === '30' ? 'selected' : '' ?>>30 derniers jours</option><option value="specific" <?= $period === 'specific' ? 'selected' : '' ?>>Date spécifique</option></select></div>
            <div class="dashboard-filter-date col-6 col-lg-2"><label class="form-label" for="dashboard-date">Date spécifique</label><input class="form-control" type="date" id="dashboard-date" name="date" value="<?= $esc($specificDate) ?>" max="<?= $esc(date('Y-m-d')) ?>"><div class="form-text">Une journée précise</div></div>
            <div class="col-6 col-lg-3"><label class="form-label" for="dashboard-office">Bureau</label><select class="form-select" id="dashboard-office" name="office_id"><option value="0">Tous les bureaux</option><?php foreach ($offices as $office): ?><option value="<?= (int) $office['id'] ?>" <?= (int) $filters['office_id'] === (int) $office['id'] ? 'selected' : '' ?>><?= $esc($office['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-lg-3"><label class="form-label" for="dashboard-department">Département</label><select class="form-select" id="dashboard-department" name="department_id"><option value="0">Tous les départements</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= (int) $filters['department_id'] === (int) $department['id'] ? 'selected' : '' ?>><?= $esc($department['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6 col-lg-3"><label class="form-label" for="dashboard-project">Projet</label><select class="form-select" id="dashboard-project" name="project_id"><option value="0">Tous les projets</option><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= (int) $filters['project_id'] === (int) $project['id'] ? 'selected' : '' ?>><?= $esc($project['code'] . ' · ' . $project['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-lg-1"><button class="btn btn-primary w-100" type="submit">Filtrer</button></div>
        </form>
    </div>
</section>

<section class="dashboard-kpis row g-3 mb-4" aria-label="Indicateurs du jour">
    <div class="col-6 col-xl-2"><article class="dashboard-kpi card"><div class="card-body"><span class="kpi-label">Effectif actif</span><strong><?= (int) ($metrics['total'] ?? 0) ?></strong><small>dans le périmètre</small></div></article></div>
    <div class="col-6 col-xl-2"><article class="dashboard-kpi dashboard-kpi-positive card"><div class="card-body"><span class="kpi-label">Présents</span><strong><?= (int) ($metrics['present'] ?? 0) ?></strong><small>pointés à la date analysée</small></div></article></div>
    <div class="col-6 col-xl-2"><article class="dashboard-kpi dashboard-kpi-danger card"><div class="card-body"><span class="kpi-label">Absents</span><strong><?= (int) ($metrics['absent'] ?? 0) ?></strong><small>à vérifier</small></div></article></div>
    <div class="col-6 col-xl-2"><article class="dashboard-kpi dashboard-kpi-warning card"><div class="card-body"><span class="kpi-label">Retards</span><strong><?= (int) ($metrics['late'] ?? 0) ?></strong><small>à la date analysée</small></div></article></div>
    <div class="col-6 col-xl-2"><article class="dashboard-kpi dashboard-kpi-info card"><div class="card-body"><span class="kpi-label">En congé</span><strong><?= (int) ($metrics['leave'] ?? 0) ?></strong><small>à la date analysée</small></div></article></div>
    <div class="col-6 col-xl-2"><article class="dashboard-kpi dashboard-kpi-blue card"><div class="card-body"><span class="kpi-label">En mission</span><strong><?= (int) ($metrics['mission'] ?? 0) ?></strong><small>à la date analysée</small></div></article></div>
</section>

<section class="dashboard-quick row g-3 mb-4" aria-label="Accès rapides et suivi administratif">
    <div class="col-lg-5"><article class="dashboard-panel dashboard-actions card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Actions rapides</h2><p class="small text-muted mb-0">Accédez directement aux opérations fréquentes.</p></div></div><div class="quick-action-grid"><a class="quick-action" href="/attendance"><span>⌁</span><strong>Mon pointage</strong><small>Enregistrer ou consulter</small></a><?php if (\App\Core\Auth::can('attendance.manage')): ?><a class="quick-action" href="/admin/attendance"><span>✓</span><strong>Pointage de masse</strong><small>Saisir pour l’équipe</small></a><?php endif; ?><?php if (\App\Core\Auth::can('personnel.view')): ?><a class="quick-action" href="/admin/employees"><span>♙</span><strong>Personnel</strong><small>Gérer les dossiers</small></a><?php endif; ?><?php if (\App\Core\Auth::can('reports.view')): ?><a class="quick-action" href="/admin/reports"><span>▤</span><strong>Rapports</strong><small>Analyser et exporter</small></a><?php endif; ?></div></div></article></div>
    <div class="col-lg-7"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Suivi administratif</h2><p class="small text-muted mb-0">Points nécessitant une action dans votre périmètre.</p></div></div><div class="admin-status-grid"><?php if (\App\Core\Auth::can('personnel.view')): ?><a href="/admin/referentials" class="admin-status-item"><strong><?= (int) ($operational['activeProjects'] ?? 0) ?></strong><span>projets actifs</span></a><a href="/admin/users/bulk-link" class="admin-status-item <?= ($operational['unlinkedEmployees'] ?? 0) > 0 ? 'is-warning' : '' ?>"><strong><?= (int) ($operational['unlinkedEmployees'] ?? 0) ?></strong><span>employés sans compte</span></a><a href="/admin/employees" class="admin-status-item <?= ($operational['contractsSoon'] ?? 0) > 0 ? 'is-warning' : '' ?>"><strong><?= (int) ($operational['contractsSoon'] ?? 0) ?></strong><span>contrats à échéance</span></a><?php endif; ?><?php if (\App\Core\Auth::can('attendance.correct')): ?><a href="/admin/attendance" class="admin-status-item <?= ($operational['pendingCorrections'] ?? 0) > 0 ? 'is-warning' : '' ?>"><strong><?= (int) ($operational['pendingCorrections'] ?? 0) ?></strong><span>corrections à valider</span></a><?php endif; ?></div></div></article></div>
</section>

<?php if (\App\Core\Auth::can('users.view')): ?>
<section class="dashboard-users row g-3 mb-4" aria-label="Synthèse des utilisateurs">
    <div class="col-lg-4"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Comptes utilisateurs</h2><p class="small text-muted mb-0">État des accès à Spisak.</p></div><a class="btn btn-sm btn-outline-primary" href="/admin/users">Gérer</a></div><div class="user-summary-grid"><div><strong><?= (int) ($userOverview['total'] ?? 0) ?></strong><span>Total</span></div><div class="is-positive"><strong><?= (int) ($userOverview['active'] ?? 0) ?></strong><span>Actifs</span></div><div class="is-warning"><strong><?= (int) ($userOverview['inactive'] ?? 0) ?></strong><span>Inactifs</span></div><div class="is-danger"><strong><?= (int) ($userOverview['locked'] ?? 0) ?></strong><span>Verrouillés</span></div></div><div class="user-link-summary"><span>Fiches employé liées</span><strong><?= (int) ($userOverview['linked'] ?? 0) ?></strong><span>Comptes sans fiche</span><strong><?= (int) ($userOverview['unlinked'] ?? 0) ?></strong></div></div></article></div>
    <div class="col-lg-3"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><h2 class="h5 mb-1">Répartition par rôle</h2><p class="small text-muted mb-3">Comptes enregistrés par profil.</p><div class="user-role-list"><?php foreach (($userOverview['roles'] ?? []) as $role): ?><div><span><?= $esc($role['role_name']) ?></span><strong><?= (int) $role['user_count'] ?></strong></div><?php endforeach; ?><?php if (empty($userOverview['roles'])): ?><p class="small text-muted mb-0">Aucun compte utilisateur.</p><?php endif; ?></div></div></article></div>
    <div class="col-lg-5"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Derniers comptes créés</h2><p class="small text-muted mb-0">Accès récemment ajoutés.</p></div></div><div class="user-recent-list"><?php foreach (($userOverview['recent'] ?? []) as $account): ?><div class="user-recent-item"><div><strong><?= $esc($account['full_name']) ?></strong><small><?= $esc($account['email']) ?> · <?= $esc($account['role_name']) ?></small></div><span class="dashboard-user-status dashboard-user-status-<?= $esc($account['status']) ?>"><?= $esc(['active' => 'Actif', 'inactive' => 'Inactif', 'locked' => 'Verrouillé'][$account['status']] ?? $account['status']) ?></span></div><?php endforeach; ?><?php if (empty($userOverview['recent'])): ?><p class="small text-muted mb-0">Aucun compte utilisateur.</p><?php endif; ?></div></div></article></div>
</section>
<?php endif; ?>

<section class="row g-4 mb-4">
    <div class="col-lg-8"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Évolution des présences</h2><p class="small text-muted mb-0">Présences, absences et retards enregistrés.</p></div><span class="chart-period"><?= $period === 'specific' ? 'Date du ' . $esc(date('d/m/Y', strtotime($analysisDate))) : ($period === '30' ? '30 jours' : '7 jours') ?></span></div><div class="chart-container"><canvas id="attendance-trend-chart" aria-label="Graphique de l’évolution des présences"></canvas></div></div></article></div>
    <div class="col-lg-4"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Répartition du jour</h2><p class="small text-muted mb-0">Statut des personnes du périmètre.</p></div></div><div class="chart-container chart-container-doughnut"><canvas id="attendance-status-chart" aria-label="Graphique de répartition des statuts"></canvas></div><div class="chart-legend"><span><i class="legend-present"></i>Présents</span><span><i class="legend-absent"></i>Absents</span><span><i class="legend-late"></i>Retards</span></div></div></article></div>
</section>

<section class="row g-4 mb-4">
    <div class="col-lg-6"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><h2 class="h5 mb-1">Présence par département</h2><p class="small text-muted mb-3">Effectif et personnes présentes à la date analysée.</p><div class="chart-container chart-container-small"><canvas id="department-chart" aria-label="Graphique de présence par département"></canvas></div></div></article></div>
    <div class="col-lg-6"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><h2 class="h5 mb-1">Présence par projet</h2><p class="small text-muted mb-3">Projets actifs dans le périmètre sélectionné.</p><div class="chart-container chart-container-small"><canvas id="project-chart" aria-label="Graphique de présence par projet"></canvas></div></div></article></div>
</section>

<section class="dashboard-roster card mb-4"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Pointage de la date analysée</h2><p class="small text-muted mb-0">Les 20 premiers dossiers de votre périmètre, classés par priorité.</p></div><a class="btn btn-sm btn-outline-primary" href="<?= \App\Core\Auth::can('attendance.manage') ? '/admin/attendance' : '/attendance' ?>">Voir le pointage complet</a></div><div class="table-responsive mt-3"><table class="table align-middle mb-0"><thead><tr><th>Employé</th><th>Département</th><th>Bureau</th><th>Statut</th><th>Arrivée</th><th>Départ</th></tr></thead><tbody><?php foreach (($todayRoster ?? []) as $row): ?><tr><td><strong><?= $esc($row['employee_name']) ?></strong><small class="d-block text-muted"><?= $esc($row['matricule']) ?></small></td><td><?= $esc($row['department_name']) ?></td><td><?= $esc($row['office_name']) ?></td><td><span class="dashboard-status dashboard-status-<?= $esc($row['attendance_status']) ?>"><?= $esc($statusLabels[$row['attendance_status']] ?? $row['attendance_status']) ?></span></td><td><?= $esc($row['check_in'] ? date('H:i', strtotime($row['check_in'])) : '—') ?></td><td><?= $esc($row['check_out'] ? date('H:i', strtotime($row['check_out'])) : '—') ?></td></tr><?php endforeach; ?><?php if (empty($todayRoster)): ?><tr><td colspan="6" class="text-center text-muted py-4">Aucun dossier dans ce périmètre.</td></tr><?php endif; ?></tbody></table></div></div></section>

<section class="row g-4">
    <div class="col-lg-7"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><div class="panel-heading"><div><h2 class="h5 mb-1">Alertes opérationnelles</h2><p class="small text-muted mb-0">Les éléments qui nécessitent votre attention.</p></div><span class="filter-count"><?= count($alerts ?? []) ?></span></div><?php if (empty($alerts)): ?><div class="dashboard-empty"><span>✓</span><div><strong>Aucune alerte à traiter</strong><p>Les indicateurs ne signalent pas d’anomalie sur cette période.</p></div></div><?php else: ?><div class="dashboard-alerts"><?php foreach ($alerts as $alert): ?><div class="dashboard-alert dashboard-alert-<?= $esc($alert['type']) ?>"><span aria-hidden="true"><?= $alert['type'] === 'warning' ? '!' : 'i' ?></span><div><strong><?= $esc($alert['title']) ?></strong><p><?= $esc($alert['text']) ?></p></div></div><?php endforeach; ?></div><?php endif; ?></div></article></div>
    <div class="col-lg-5"><article class="dashboard-panel card h-100"><div class="card-body p-3 p-lg-4"><h2 class="h5 mb-1">Taux sur la période</h2><p class="small text-muted mb-4">Calculé sur les pointages enregistrés.</p><div class="rate-row"><span>Présence globale</span><strong><?= $esc($metrics['presenceRate'] ?? 0) ?>%</strong></div><div class="progress mb-3"><div class="progress-bar bg-success" style="width: <?= min(100, (float) ($metrics['presenceRate'] ?? 0)) ?>%"></div></div><div class="rate-row"><span>Absentéisme</span><strong><?= $esc($metrics['absenceRate'] ?? 0) ?>%</strong></div><div class="progress mb-3"><div class="progress-bar bg-danger" style="width: <?= min(100, (float) ($metrics['absenceRate'] ?? 0)) ?>%"></div></div><p class="small text-muted mb-0"><?= (int) ($metrics['recorded'] ?? 0) ?> pointage(s) analysé(s) sur la période.</p></div></article></div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const dashboardPeriod = document.getElementById('dashboard-period');
    const dashboardDate = document.getElementById('dashboard-date');
    dashboardDate?.addEventListener('change', () => {
        if (dashboardDate.value && dashboardPeriod) dashboardPeriod.value = 'specific';
    });
    dashboardPeriod?.addEventListener('change', () => {
        if (dashboardPeriod.value !== 'specific' && dashboardDate) dashboardDate.value = '';
    });
    const trend = <?= json_encode($trend ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    const departments = <?= json_encode($departmentsChart ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    const projects = <?= json_encode($projectsChart ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    const metrics = <?= json_encode(['present' => (int) ($metrics['present'] ?? 0), 'absent' => (int) ($metrics['absent'] ?? 0), 'late' => (int) ($metrics['late'] ?? 0)], JSON_THROW_ON_ERROR) ?>;
    const colors = { navy: '#17324d', blue: '#1769aa', teal: '#087f7b', green: '#329b6b', red: '#c85d64', amber: '#d28a32', grid: '#e5edf2', muted: '#687789' };
    const base = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } };
    const canvas = (id) => document.getElementById(id);
    if (typeof Chart === 'undefined') return;
    new Chart(canvas('attendance-trend-chart'), { type: 'line', data: { labels: trend.map((item) => item.work_date.slice(5)), datasets: [{ label: 'Présents', data: trend.map((item) => item.present_count), borderColor: colors.teal, backgroundColor: 'rgba(8,127,123,.1)', fill: true, tension: .35 }, { label: 'Absents', data: trend.map((item) => item.absent_count), borderColor: colors.red, backgroundColor: 'transparent', tension: .35 }, { label: 'Retards', data: trend.map((item) => item.late_count), borderColor: colors.amber, backgroundColor: 'transparent', tension: .35 }] }, options: { ...base, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: colors.grid } }, x: { grid: { display: false } } } } });
    new Chart(canvas('attendance-status-chart'), { type: 'doughnut', data: { labels: ['Présents', 'Absents', 'Retards'], datasets: [{ data: [metrics.present, metrics.absent, metrics.late], backgroundColor: [colors.teal, colors.red, colors.amber], borderWidth: 0 }] }, options: { ...base, cutout: '70%', plugins: { legend: { display: false } } } });
    new Chart(canvas('department-chart'), { type: 'bar', data: { labels: departments.map((item) => item.label), datasets: [{ label: 'Effectif', data: departments.map((item) => item.total), backgroundColor: colors.navy, borderRadius: 4 }, { label: 'Présents', data: departments.map((item) => item.present), backgroundColor: colors.teal, borderRadius: 4 }] }, options: { ...base, indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: colors.grid } }, y: { grid: { display: false } } } } });
    new Chart(canvas('project-chart'), { type: 'bar', data: { labels: projects.map((item) => item.code), datasets: [{ label: 'Effectif', data: projects.map((item) => item.total), backgroundColor: colors.blue, borderRadius: 4 }, { label: 'Présents', data: projects.map((item) => item.present), backgroundColor: colors.teal, borderRadius: 4 }] }, options: { ...base, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: colors.grid } }, x: { grid: { display: false } } } } });
});
</script>
