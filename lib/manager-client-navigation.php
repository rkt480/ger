<?php

declare(strict_types=1);

function crm_manager_client_return_url(int $clientId, string $savedOrError, string $kind): string
{
    $isClientDetail = ($_POST['return_to_client'] ?? '') === '1' && $clientId > 0;
    $destination = $isClientDetail ? 'manager-client.php?id=' . $clientId : 'manager-dashboard.php';
    $parameters = [$kind => $savedOrError];

    if ($isClientDetail) {
        $panel = is_scalar($_POST['return_panel'] ?? null) ? (string) $_POST['return_panel'] : '';
        if (in_array($panel, ['manager', 'accounts', 'schedule', 'reports'], true)) {
            $parameters['open_panel'] = $panel;
        }
    }

    return $destination . '?' . http_build_query($parameters);
}
