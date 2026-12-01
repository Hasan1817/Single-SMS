<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Services/NumberAllocationService.php';

$released = NumberAllocationService::releaseExpiredAllocations();
echo "[" . gmdate('Y-m-d H:i:s') . "] Released expired allocations: {$released}\n";