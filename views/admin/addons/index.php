<?php $this->extend('layouts.admin'); ?>

<div class="page-header" style="flex-wrap: wrap; gap: 14px;">
    <div>
        <h1 class="page-title">Addons</h1>
        <p class="page-subtitle">Upload, manage, activate, deactivate, and remove single-file <code>.php</code> addons for your panel.</p>
    </div>
    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
        <a href="<?= \Pterodactyl\Core\View::e($marketplaceUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
            Get Addons
        </a>
        <a href="<?= \Pterodactyl\Core\View::e($marketplaceUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
            Suggest an Addon
        </a>
    </div>
</div>

<!-- Addon Stats -->
<div class="addon-stats-grid">
    <div class="addon-stat-card">
        <div class="addon-stat-value"><?= (int)$stats['total'] ?></div>
        <div class="addon-stat-label">Installed Addons</div>
    </div>
    <div class="addon-stat-card">
        <div class="addon-stat-value" style="color: #10b981;"><?= (int)$stats['active'] ?></div>
        <div class="addon-stat-label">Active</div>
    </div>
    <div class="addon-stat-card">
        <div class="addon-stat-value" style="color: #9ca3af;"><?= (int)$stats['inactive'] ?></div>
        <div class="addon-stat-label">Inactive</div>
    </div>
    <div class="addon-stat-card">
        <div class="addon-stat-value" style="color: <?= (int)$stats['incompatible'] > 0 ? '#ef4444' : '#6b7280' ?>;"><?= (int)$stats['incompatible'] ?></div>
        <div class="addon-stat-label">Compatibility Errors</div>
    </div>
</div>

<!-- Upload Addon Card -->
<div class="card">
    <div class="card-header" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
        <span>Upload Addon (<code>.php</code>)</span>
        <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">
            Download official &amp; community addons from
            <a href="<?= \Pterodactyl\Core\View::e($marketplaceUrl) ?>" target="_blank" rel="noopener noreferrer" style="color: var(--text-primary); text-decoration: underline;">maynathosting.ct.ws/ptero/addons</a>
        </span>
    </div>
    <div class="card-body">
        <form action="/admin/addons/upload" method="POST" enctype="multipart/form-data" id="addon-upload-form">
            <?= \Pterodactyl\Core\View::csrf() ?>
            <div class="addon-upload-zone" id="addon-upload-zone">
                <div style="flex: 1; min-width: 240px;">
                    <input type="file" name="addon_file" id="addon-file-input" accept=".php,text/x-php,application/x-php" required class="form-control" style="padding: 8px 10px;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 6px;">
                        Only single-file <code>.php</code> addons (max 5 MB). Newly uploaded addons start as <strong>Inactive</strong> so you can review compatibility before activating.
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" style="white-space: nowrap;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                    Upload Addon
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Installed Addons List -->
<div class="card">
    <div class="card-header" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
        <span>Installed Addons (<?= (int)$stats['total'] ?>)</span>
        <span style="font-size: 12px; font-weight: 400; color: var(--text-muted);">
            Directory: <code>addons/</code> &bull; Panel v<?= \Pterodactyl\Core\View::e($panelVersion) ?> &bull; PHP <?= \Pterodactyl\Core\View::e(PHP_VERSION) ?>
        </span>
    </div>
    <div class="card-body">
        <?php if (empty($addons)): ?>
            <div style="text-align: center; padding: 36px 20px; color: var(--text-secondary);">
                <div style="font-size: 16px; font-weight: 600; color: var(--text-heading); margin-bottom: 6px;">No addons installed yet</div>
                <p style="font-size: 13px; max-width: 480px; margin: 0 auto 16px; color: var(--text-muted);">
                    Upload a <code>.php</code> addon file above or browse available addons (and suggest new ideas) on the marketplace.
                </p>
                <a href="<?= \Pterodactyl\Core\View::e($marketplaceUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                    Open maynathosting.ct.ws/ptero/addons &rarr;
                </a>
            </div>
        <?php else: ?>
            <div class="addon-list">
                <?php foreach ($addons as $filename => $addon): ?>
                    <?php
                    $isActive = !empty($addon['enabled']);
                    $compatErrors = $addon['compatibility_errors'] ?? [];
                    $compatWarnings = $addon['compatibility_warnings'] ?? [];
                    $hasErrors = !empty($compatErrors);
                    $type = (string)($addon['type'] ?? 'feature');
                    $typeBadgeClass = match ($type) {
                        'theme' => 'addon-badge-theme',
                        'mixed' => 'addon-badge-mixed',
                        default => 'addon-badge-feature',
                    };
                    $typeLabel = ucfirst($type);
                    $sizeKb = number_format(((int)($addon['size'] ?? 0)) / 1024, 1);
                    ?>
                    <div class="addon-card <?= $hasErrors ? 'addon-incompatible' : '' ?>">
                        <div class="addon-card-header">
                            <div style="flex: 1; min-width: 240px;">
                                <div class="addon-title-row">
                                    <span class="addon-name"><?= \Pterodactyl\Core\View::e($addon['name']) ?></span>
                                    <span class="addon-badge <?= $isActive ? 'addon-badge-active' : 'addon-badge-inactive' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                    <span class="addon-badge <?= $typeBadgeClass ?>">
                                        <?= \Pterodactyl\Core\View::e($typeLabel) ?>
                                    </span>
                                    <?php if ($hasErrors): ?>
                                        <span class="addon-badge addon-badge-error">Incompatible</span>
                                    <?php endif; ?>
                                </div>

                                <div class="addon-meta">
                                    <span><strong>v<?= \Pterodactyl\Core\View::e($addon['version']) ?></strong></span>
                                    <span>By <?= \Pterodactyl\Core\View::e($addon['author']) ?></span>
                                    <span>ID: <code><?= \Pterodactyl\Core\View::e($addon['id']) ?></code></span>
                                    <span>File: <code>addons/<?= \Pterodactyl\Core\View::e($filename) ?></code> (<?= $sizeKb ?> KB)</span>
                                </div>

                                <?php if (!empty($addon['description'])): ?>
                                    <div class="addon-description"><?= \Pterodactyl\Core\View::e($addon['description']) ?></div>
                                <?php endif; ?>

                                <?php if (!empty($addon['provides']) || !empty($addon['conflicts'])): ?>
                                    <div class="addon-meta" style="margin-top: 8px;">
                                        <?php if (!empty($addon['provides'])): ?>
                                            <span>Provides: <code><?= \Pterodactyl\Core\View::e(implode(', ', $addon['provides'])) ?></code></span>
                                        <?php endif; ?>
                                        <?php if (!empty($addon['conflicts'])): ?>
                                            <span>Conflicts with: <code><?= \Pterodactyl\Core\View::e(implode(', ', $addon['conflicts'])) ?></code></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="addon-actions">
                                <?php if ($isActive): ?>
                                    <form action="/admin/addons/toggle" method="POST" style="margin: 0;"
                                          class="js-addon-confirm-form"
                                          data-confirm-title="Deactivate Addon"
                                          data-confirm-message="Are you sure you want to deactivate &quot;<?= \Pterodactyl\Core\View::e($addon['name']) ?>&quot;?"
                                          data-confirm-btn="Deactivate"
                                          data-confirm-danger="true">
                                        <?= \Pterodactyl\Core\View::csrf() ?>
                                        <input type="hidden" name="filename" value="<?= \Pterodactyl\Core\View::e($filename) ?>">
                                        <input type="hidden" name="action" value="disable">
                                        <button type="submit" class="btn btn-sm btn-warning-outline">Deactivate</button>
                                    </form>
                                <?php else: ?>
                                    <form action="/admin/addons/toggle" method="POST" style="margin: 0;"
                                          class="js-addon-confirm-form"
                                          data-confirm-title="Activate Addon"
                                          data-confirm-message="Are you sure you want to activate &quot;<?= \Pterodactyl\Core\View::e($addon['name']) ?>&quot;?"
                                          data-confirm-btn="Activate"
                                          data-confirm-danger="false">
                                        <?= \Pterodactyl\Core\View::csrf() ?>
                                        <input type="hidden" name="filename" value="<?= \Pterodactyl\Core\View::e($filename) ?>">
                                        <input type="hidden" name="action" value="enable">
                                        <button type="submit" class="btn btn-sm btn-success">Activate</button>
                                    </form>
                                <?php endif; ?>

                                <form action="/admin/addons/delete" method="POST" style="margin: 0;"
                                      class="js-addon-confirm-form"
                                      data-confirm-title="Delete Addon"
                                      data-confirm-message="Are you sure you want to permanently delete &quot;<?= \Pterodactyl\Core\View::e($addon['name']) ?>&quot;? The file addons/<?= \Pterodactyl\Core\View::e($filename) ?> will be removed from disk and this cannot be undone."
                                      data-confirm-btn="Delete Permanently"
                                      data-confirm-danger="true">
                                    <?= \Pterodactyl\Core\View::csrf() ?>
                                    <input type="hidden" name="filename" value="<?= \Pterodactyl\Core\View::e($filename) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </div>
                        </div>

                        <?php if ($hasErrors): ?>
                            <div class="addon-compat-box is-error">
                                <strong>&#9888; Compatibility Error:</strong>
                                <ul>
                                    <?php foreach ($compatErrors as $errMsg): ?>
                                        <li><?= \Pterodactyl\Core\View::e($errMsg) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($compatWarnings)): ?>
                            <div class="addon-compat-box is-warning">
                                <strong>&#9432; Notice:</strong>
                                <ul>
                                    <?php foreach ($compatWarnings as $warnMsg): ?>
                                        <li><?= \Pterodactyl\Core\View::e($warnMsg) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Confirmation modal for Activate, Deactivate, and Delete actions
    document.querySelectorAll('.js-addon-confirm-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            if (form.dataset.confirmed === '1') {
                return;
            }
            e.preventDefault();

            const title = form.dataset.confirmTitle || 'Confirm Action';
            const message = form.dataset.confirmMessage || 'Are you sure you want to proceed?';
            const confirmText = form.dataset.confirmBtn || 'Confirm';
            const isDanger = form.dataset.confirmDanger !== 'false';

            const ok = (window.App && typeof window.App.confirm === 'function')
                ? await window.App.confirm(message, { title, confirmText, danger: isDanger })
                : window.confirm(message);

            if (ok) {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });
    });

    // Drag & drop highlight on upload box
    const zone = document.getElementById('addon-upload-zone');
    const fileInput = document.getElementById('addon-file-input');
    if (zone && fileInput) {
        ['dragenter', 'dragover'].forEach((evt) => {
            zone.addEventListener(evt, (e) => {
                e.preventDefault();
                zone.classList.add('dragover');
            });
        });
        ['dragleave', 'drop'].forEach((evt) => {
            zone.addEventListener(evt, (e) => {
                e.preventDefault();
                zone.classList.remove('dragover');
            });
        });
        zone.addEventListener('drop', (e) => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
            }
        });
    }
});
</script>
