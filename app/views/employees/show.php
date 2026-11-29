<div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-3">
    <div>
        <div class="eyebrow mb-2">Dossier employé</div>
        <h1 class="h2 mb-1"><?= htmlspecialchars($employee['last_name'] . ' ' . $employee['first_name']) ?></h1>
        <p class="text-muted mb-0"><?= htmlspecialchars($employee['matricule']) ?> · <?= htmlspecialchars($employee['job_title']) ?></p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" href="/admin/employees/<?= (int) $employee['id'] ?>/badge.pdf">Badge PDF</a>
        <a class="btn btn-outline-primary" href="/admin/employees/<?= (int) $employee['id'] ?>/badge.png">Badge PNG</a>
        <?php if (\App\Core\Auth::can('personnel.edit')): ?><form method="post" action="/admin/employees/<?= (int) $employee['id'] ?>/qr/rotate" onsubmit="return confirm('Révoquer le QR actuel ? Les anciens badges ne fonctionneront plus.');"><?= \App\Core\Csrf::field() ?><button class="btn btn-outline-danger" type="submit">Révoquer le QR</button></form><?php endif; ?>
        <a class="btn btn-outline-primary" href="/admin/employees/<?= (int) $employee['id'] ?>/edit">Modifier</a>
        <?php if (\App\Core\Auth::can('personnel.delete')): ?><form method="post" action="/admin/employees/<?= (int) $employee['id'] ?>/delete" onsubmit="return confirm('Supprimer définitivement cet employé ?');"><?= \App\Core\Csrf::field() ?><button class="btn btn-outline-danger" type="submit">Supprimer</button></form><?php endif; ?>
        <a class="btn btn-outline-secondary" href="/admin/employees">Retour</a>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h2 class="h5">Informations</h2>
        <dl class="row mb-0">
            <dt class="col-5 text-muted">Type</dt><dd class="col-7"><?= htmlspecialchars($employee['type_name']) ?></dd>
            <dt class="col-5 text-muted">Département</dt><dd class="col-7"><?= htmlspecialchars($employee['department_name'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">Base</dt><dd class="col-7"><?= htmlspecialchars($employee['office_name'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">E-mail</dt><dd class="col-7"><?= htmlspecialchars($employee['email'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">Téléphone</dt><dd class="col-7"><?= htmlspecialchars($employee['phone'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">Statut</dt><dd class="col-7"><span class="badge text-bg-success"><?= htmlspecialchars($employee['status']) ?></span></dd>
        </dl>
    </div></div></div>
    <div class="col-lg-7"><div class="card"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center gap-2">
            <div><h2 class="h5 mb-1">Projets affectés</h2><p class="small text-muted mb-0">Le total des affectations est limité à 100 %.</p></div>
            <span class="badge text-bg-light"><?= count($assignments) ?> projet(s)</span>
        </div>
        <div class="mt-3">
            <?php foreach ($assignments as $assignment): ?>
                <div class="border rounded p-3 mb-2"><div class="d-flex justify-content-between align-items-start gap-3"><div>
                    <strong><?= htmlspecialchars($assignment['code'] . ' · ' . $assignment['name']) ?></strong>
                    <small class="d-block text-muted"><?= htmlspecialchars($assignment['role_title'] ?: 'Membre équipe') ?> · <?= htmlspecialchars($assignment['allocation_percent']) ?> %</small>
                    <small class="d-block text-muted mt-1"><?= htmlspecialchars($assignment['start_date'] ?: 'Début non défini') ?> → <?= htmlspecialchars($assignment['end_date'] ?: 'En cours') ?></small>
                </div><form method="post" action="/admin/employees/<?= (int) $employee['id'] ?>/assignments/<?= (int) $assignment['id'] ?>/delete" onsubmit="return confirm('Retirer cette affectation ?');">
                    <?= \App\Core\Csrf::field() ?><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button>
                </form></div></div>
            <?php endforeach; ?>
            <?php if (!$assignments): ?><p class="text-muted">Aucune affectation pour le moment.</p><?php endif; ?>
        </div>
        <details class="mt-3"><summary class="btn btn-sm btn-outline-primary">Affecter à un projet</summary>
            <form method="post" action="/admin/employees/<?= (int) $employee['id'] ?>/assign" class="row g-2 mt-1">
                <?= \App\Core\Csrf::field() ?>
                <div class="col-12"><label class="form-label" for="project_id">Projet</label><select class="form-select" id="project_id" name="project_id" required><option value="">Choisir un projet</option><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= htmlspecialchars($project['code'] . ' · ' . $project['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label" for="allocation_percent">Affectation (%)</label><input class="form-control" id="allocation_percent" type="number" min="0.01" max="100" step="0.01" name="allocation_percent" value="100" required></div>
                <div class="col-md-8"><label class="form-label" for="role_title">Rôle</label><input class="form-control" id="role_title" name="role_title" placeholder="Rôle sur le projet"></div>
                <div class="col-md-6"><label class="form-label" for="start_date">Date de début</label><input class="form-control" id="start_date" type="date" name="start_date"></div>
                <div class="col-md-6"><label class="form-label" for="end_date">Date de fin</label><input class="form-control" id="end_date" type="date" name="end_date"></div>
                <div class="col-12"><p class="small text-muted mb-2">Laissez la date de fin vide pour une affectation en cours.</p><button class="btn btn-primary btn-sm">Enregistrer l’affectation</button></div>
            </form>
        </details>
    </div></div></div>
</div>
