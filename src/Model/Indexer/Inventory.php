<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model\Indexer;

use Infrangible\IndexPartial\Model\Indexer;

/**
 * Updates the index inventory (Magento Inventory) for the collected products.
 */
class Inventory extends Indexer
{
    /**
     * Returns the name of the index for the log.
     *
     * @return string
     */
    protected function getIndexName(): string
    {
        return 'inventory index';
    }
}
