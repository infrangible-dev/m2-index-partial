<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Console\Script;

use Infrangible\IndexPartial\Helper\Data;

/**
 * Rebuilds the URL rewrites of the given or all categories and their products.
 */
class CategoryUrlRewrite extends UrlRewrite
{
    /**
     * Returns the code of the index.
     *
     * @return string
     */
    protected function getIndexCode(): string
    {
        return Data::PROCESS_CATALOG_URL_REWRITE_CATEGORY;
    }

    /**
     * Returns the name of the option with the IDs.
     *
     * @return string
     */
    protected function getOptionName(): string
    {
        return 'category_id';
    }

    /**
     * Returns the message after the URL rewrites are rebuilt.
     *
     * @return string
     */
    protected function getMessage(): string
    {
        return 'Category url rewrites have been rebuilt successfully';
    }
}
