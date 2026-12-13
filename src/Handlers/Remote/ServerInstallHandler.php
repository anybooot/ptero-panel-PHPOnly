<?php

declare(strict_types=1);

namespace Pterodactyl\Handlers\Remote;

use Pterodactyl\Core\Database;
use Pterodactyl\Core\Request;
use Pterodactyl\Core\Response;

/**
 * Handles Egg installation script delivery and installation completion status from Wings.
 */
class ServerInstallHandler
{
    public function getInstallData(Request $request, string $uuid): Response
    {
        $node = $request->getAttribute('node');
        $server = Database::queryOne(
            "SELECT * FROM `servers` WHERE `uuid` = :uuid LIMIT 1",
            ['uuid' => $uuid]
        );

        if (!$server || ((int)$server['node_id']) !== ((int)$node['id'])) {
            return Response::json(['error' => 'Server not found on this node.'], 404);
        }

        $egg = Database::queryOne(
            "SELECT * FROM `eggs` WHERE `id` = :id LIMIT 1",
            ['id' => $server['egg_id']]
        );

        // Support official Pterodactyl egg inheritance (copy_script_from) while keeping custom eggs intact
        $scriptEgg = $egg;
        if (!empty($egg['copy_script_from']) && empty(trim((string)($egg['script_install'] ?? '')))) {
            $parentEgg = Database::queryOne(
                "SELECT * FROM `eggs` WHERE `id` = :id LIMIT 1",
                ['id' => (int)$egg['copy_script_from']]
            );
            if ($parentEgg) {
                $scriptEgg = $parentEgg;
            }
        }

        $container = trim((string)($scriptEgg['script_container'] ?? ''));
        if ($container === '') {
            $container = trim((string)($scriptEgg['copy_script_container'] ?? ''));
        }
        if ($container === '') {
            $container = 'ghcr.io/pterodactyl/installers:alpine';
        }

        $entrypoint = trim((string)($scriptEgg['script_entry'] ?? ''));
        if ($entrypoint === '') {
            $entrypoint = trim((string)($scriptEgg['copy_script_entry'] ?? ''));
        }
        if ($entrypoint === '') {
            $entrypoint = 'ash';
        }

        $script = (string)($scriptEgg['script_install'] ?? '');
        if (trim($script) === '') {
            $script = (string)($scriptEgg['copy_script_install'] ?? '');
        }

        return Response::json([
            'container_image' => $container,
            'entrypoint' => $entrypoint,
            'script' => $script,
        ]);
    }

    public function handleInstallComplete(Request $request, string $uuid): Response
    {
        $node = $request->getAttribute('node');
        $server = Database::queryOne(
            "SELECT * FROM `servers` WHERE `uuid` = :uuid LIMIT 1",
            ['uuid' => $uuid]
        );

        if (!$server || ((int)$server['node_id']) !== ((int)$node['id'])) {
            return Response::json(['error' => 'Server not found on this node.'], 404);
        }

        $successful = $request->boolean('successful');
        $reinstall = $request->boolean('reinstall');

        $status = null;
        if (!$successful) {
            $status = $reinstall ? 'reinstall_failed' : 'install_failed';
        } else {
            // Mark as starting so panel doesn't flash offline while server boots after install/download
            $status = 'starting';
        }

        if ($server['status'] === 'suspended') {
            $status = 'suspended';
        }

        Database::execute(
            "UPDATE `servers` SET `status` = :status, `installed_at` = NOW() WHERE `id` = :id",
            ['status' => $status, 'id' => $server['id']]
        );

        // Auto-start server after reinstall finishes (for initial create, Wings already receives start_on_completion: true)
        if ($successful && $reinstall && $status !== 'suspended') {
            try {
                \Pterodactyl\Wings\WingsClient::sendPowerAction($node, $server['uuid'], 'start');
            } catch (\Throwable) {
                // If node already started it or lock is held, ignore safely
            }
        }

        return Response::noContent();
    }
}
