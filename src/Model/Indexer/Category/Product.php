<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model\Indexer\Category;

use Infrangible\IndexPartial\Model\Indexer;

/**
 * Updates the index catalog_category_product for the collected categories.
 */
class Product extends Indexer
{
    /**
     * Returns the name of the index for the log.
     *
     * @return string
     */
    protected function getIndexName(): string
    {
        return 'category product index';
    }

    /**
     * Returns the name of the entities for the log.
     *
     * @return string
     */
    protected function getEntityName(): string
    {
        return 'category(ies)';
    }
}
