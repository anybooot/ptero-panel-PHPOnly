<?php

declare(strict_types=1);

namespace Pterodactyl\Handlers\Admin;

use Pterodactyl\Core\AddonManager;
use Pterodactyl\Core\Request;
use Pterodactyl\Core\Response;
use Pterodactyl\Core\Session;
use Pterodactyl\Core\View;

/**
 * Handles Admin Addon management (list, upload, activate/deactivate, delete).
 */
class AddonHandler
{
    public function index(Request $request): Response
    {
        $user = $request->getAttribute('user');
        $addons = AddonManager::reload();
        $stats = AddonManager::stats();

        $html = View::render('admin.addons.index', [
            'user' => $user,
            'addons' => $addons,
            'stats' => $stats,
            'marketplaceUrl' => AddonManager::getMarketplaceUrl(),
            'addonsDir' => AddonManager::getAddonsDir(),
            'panelVersion' => AddonManager::PANEL_VERSION,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error'),
            'activeAdminTab' => 'addons',
        ]);

        return Response::html($html);
    }

    public function upload(Request $request): Response
    {
        if (empty($_FILES['addon_file'])) {
            Session::flash('error', 'Please select a .php addon file to upload.');
            return Response::redirect('/admin/addons');
        }

        $result = AddonManager::upload($_FILES['addon_file']);
        if ($result['ok']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        return Response::redirect('/admin/addons');
    }

    public function toggle(Request $request): Response
    {
        $filename = (string)$request->input('filename', '');
        $action = strtolower(trim((string)$request->input('action', '')));

        if ($filename === '') {
            Session::flash('error', 'Missing addon filename.');
            return Response::redirect('/admin/addons');
        }

        if ($action === 'enable' || $action === 'activate') {
            $result = AddonManager::enable($filename);
        } elseif ($action === 'disable' || $action === 'deactivate') {
            $result = AddonManager::disable($filename);
        } else {
            Session::flash('error', 'Invalid action requested.');
            return Response::redirect('/admin/addons');
        }

        if ($result['ok']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        return Response::redirect('/admin/addons');
    }

    public function delete(Request $request): Response
    {
        $filename = (string)$request->input('filename', '');
        if ($filename === '') {
            Session::flash('error', 'Missing addon filename.');
            return Response::redirect('/admin/addons');
        }

        $result = AddonManager::delete($filename);
        if ($result['ok']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        return Response::redirect('/admin/addons');
    }
}
