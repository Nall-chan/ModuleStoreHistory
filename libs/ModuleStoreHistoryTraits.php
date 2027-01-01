<?php

declare(strict_types=1);
/**
 * @addtogroup modulestorehistory
 * @{
 *
 * @file          ModuleStoreHistoryTraits.php
 *
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 *
 * @version       1.04
 *
 * Lädt die Konstanten, den Store-Client und die Helper-Klassen in den Namespace ModuleStoreHistory.
 */

namespace ModuleStoreHistory;

require_once __DIR__ . '/ModuleStoreHistoryConstants.php';
require_once __DIR__ . '/StoreClient.php';
require_once __DIR__ . '/TileStatistics.php';

eval('declare(strict_types=1);namespace ModuleStoreHistory {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace ModuleStoreHistory {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace ModuleStoreHistory {?>' . file_get_contents(__DIR__ . '/../libs/helper/ReplicationHelper.php') . '}');
eval('declare(strict_types=1);namespace ModuleStoreHistory {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableHelper.php') . '}');

/* @} */
