<?php $this->extend('layouts.main'); ?>

<?php $this->start('subnav'); ?>
<nav class="subnav">
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'control.console') || \Pterodactyl\Security\Gate::allows($user, $server, 'control.start') || \Pterodactyl\Security\Gate::allows($user, $server, 'control.restart') || \Pterodactyl\Security\Gate::allows($user, $server, 'control.stop')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>" class="<?= ($activeTab ?? '') === 'console' ? 'active' : '' ?>">Console</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'file.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/files" class="<?= ($activeTab ?? '') === 'files' ? 'active' : '' ?>">Files</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'database.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/databases" class="<?= ($activeTab ?? '') === 'databases' ? 'active' : '' ?>">Databases</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'schedule.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/schedules" class="<?= ($activeTab ?? '') === 'schedules' ? 'active' : '' ?>">Schedules</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'user.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/users" class="<?= ($activeTab ?? '') === 'users' ? 'active' : '' ?>">Users</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'backup.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/backups" class="<?= ($activeTab ?? '') === 'backups' ? 'active' : '' ?>">Backups</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'allocation.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/network" class="<?= ($activeTab ?? '') === 'network' ? 'active' : '' ?>">Network</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'startup.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/startup" class="<?= ($activeTab ?? '') === 'startup' ? 'active' : '' ?>">Startup</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'settings.rename') || \Pterodactyl\Security\Gate::allows($user, $server, 'settings.reinstall') || \Pterodactyl\Security\Gate::allows($user, $server, 'file.sftp') || \Pterodactyl\Security\Gate::isRootAdmin($user) || ((int)$user['id'] === (int)$server['owner_id'])): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/settings" class="<?= ($activeTab ?? '') === 'settings' ? 'active' : '' ?>">Settings</a>
    <?php endif; ?>
    <?php if (\Pterodactyl\Security\Gate::allows($user, $server, 'activity.read')): ?>
        <a href="/server/<?= $server['uuidShort'] ?>/activity" class="<?= ($activeTab ?? '') === 'activity' ? 'active' : '' ?>">Activity</a>
    <?php endif; ?>
    <?php if (!empty($user['root_admin'])): ?>
        <a href="/admin/servers/view/<?= $server['id'] ?>" target="_blank" style="color: #cbd5e1;" title="View in Admin Panel">↗ Admin</a>
    <?php endif; ?>
    <?php
        $addonServerTabs = \Pterodactyl\Core\AddonManager::getServerNavItems($server ?? [], $user ?? null);
        $hasActiveAddonTab = false;
        foreach ($addonServerTabs as $addonTab) {
            if (($activeTab ?? '') === $addonTab['tab']) {
                $hasActiveAddonTab = true;
                break;
            }
        }
    ?>
    <?php if (!empty($addonServerTabs)): ?>
        <button type="button"
                id="subnav-addon-more-btn"
                class="subnav-more-btn<?= $hasActiveAddonTab ? ' active' : '' ?>"
                aria-haspopup="true"
                aria-expanded="false"
                aria-controls="subnav-addon-menu"
            title="More tabs">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="20" y2="18"></line>
            </svg>
            <span>More</span>
        </button>
    <?php endif; ?>
</nav>
<?php if (!empty($addonServerTabs)): ?>
<div id="subnav-addon-menu" class="subnav-addon-menu" role="menu" aria-hidden="true">
    <?php foreach ($addonServerTabs as $addonTab): ?>
        <?php $isAddonTabActive = (($activeTab ?? '') === $addonTab['tab']); ?>
        <a href="<?= \Pterodactyl\Core\View::e($addonTab['url']) ?>"
           class="subnav-addon-item<?= $isAddonTabActive ? ' active' : '' ?>"
           role="menuitem">
            <?php if (!empty($addonTab['icon'])): ?>
                <span class="subnav-addon-icon"><?= \Pterodactyl\Core\View::e($addonTab['icon']) ?></span>
            <?php endif; ?>
            <span><?= \Pterodactyl\Core\View::e($addonTab['label']) ?></span>
        </a>
    <?php endforeach; ?>
</div>
<script>
(function () {
    var btn = document.getElementById('subnav-addon-more-btn');
    var menu = document.getElementById('subnav-addon-menu');
    if (!btn || !menu) return;

    function positionMenu() {
        var rect = btn.getBoundingClientRect();
        var menuWidth = menu.offsetWidth || 200;
        var left = rect.left;
        if (left < 8) left = 8;
        if (left + menuWidth > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - menuWidth - 8);
        }
        menu.style.top = (rect.bottom + 4) + 'px';
        menu.style.left = left + 'px';
    }

    function openMenu() {
        menu.classList.add('open');
        menu.setAttribute('aria-hidden', 'false');
        btn.setAttribute('aria-expanded', 'true');
        positionMenu();
    }

    function closeMenu() {
        menu.classList.remove('open');
        menu.setAttribute('aria-hidden', 'true');
        btn.setAttribute('aria-expanded', 'false');
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (menu.classList.contains('open')) {
            closeMenu();
        } else {
            openMenu();
        }
    });

    document.addEventListener('click', function (e) {
        if (!menu.classList.contains('open')) return;
        if (!menu.contains(e.target) && !btn.contains(e.target)) {
            closeMenu();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menu.classList.contains('open')) {
            closeMenu();
            btn.focus();
        }
    });

    window.addEventListener('resize', function () {
        if (menu.classList.contains('open')) positionMenu();
    });

    window.addEventListener('scroll', function () {
        if (menu.classList.contains('open')) positionMenu();
    }, true);
})();
</script>
<?php endif; ?>
<?php $this->end(); ?>

<?= $content ?>
