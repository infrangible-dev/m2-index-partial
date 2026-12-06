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
 * Updates the index catalogsearch_fulltext for the collected products.
 */
class CatalogSearch extends Indexer
{
    /**
     * Returns the name of the index for the log.
     *
     * @return string
     */
    protected function getIndexName(): string
    {
        return 'catalog search index';
    }
}
