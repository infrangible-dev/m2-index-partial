<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Helper;

use Infrangible\Core\Helper\Stores;
use Infrangible\IndexPartial\Model\Indexer;
use Infrangible\IndexPartial\Model\TransientIndexer;
use Infrangible\IndexPartial\Model\TransientIndexer\CategoryUrlRewrite;
use Infrangible\IndexPartial\Model\TransientIndexer\ProductUrlRewrite;
use Infrangible\IndexPartial\Model\TransientIndexerFactory;
use InvalidArgumentException;
use Magento\Framework\ObjectManagerInterface;
use UnexpectedValueException;

/**
 * The codes of the indexes that can be updated for single entities, and the creation of their indexers.
 */
class Data
{
    /** @var string */
    public const PROCESS_CATALOGINVENTORY_STOCK = 'cataloginventory_stock';

    /** @var string */
    public const PROCESS_CATALOGSEARCH_FULLTEXT = 'catalogsearch_fulltext';

    /** @var string */
    public const PROCESS_CATALOG_CATEGORY_FLAT = 'catalog_category_flat';

    /** @var string */
    public const PROCESS_CATALOG_CATEGORY_PRODUCT = 'catalog_category_product';

    /** @var string */
    public const PROCESS_CATALOG_PRODUCT_ATTRIBUTE = 'catalog_product_attribute';

    /** @var string */
    public const PROCESS_CATALOG_PRODUCT_CATEGORY = 'catalog_product_category';

    /** @var string */
    public const PROCESS_CATALOG_PRODUCT_FLAT = 'catalog_product_flat';

    /** @var string */
    public const PROCESS_CATALOG_PRODUCT_PRICE = 'catalog_product_price';

    /** @var string */
    public const PROCESS_CATALOG_URL_REWRITE_CATEGORY = 'catalog_url_category';

    /** @var string */
    public const PROCESS_CATALOG_URL_REWRITE_PRODUCT = 'catalog_url_product';

    /** @var string */
    public const PROCESS_INVENTORY_STOCK = 'inventory';

    /**
     * @param Stores $storeHelper
     * @param ObjectManagerInterface $objectManager
     * @param TransientIndexerFactory $transientIndexerFactory
     */
    public function __construct(
        protected Stores $storeHelper,
        protected ObjectManagerInterface $objectManager,
        protected TransientIndexerFactory $transientIndexerFactory
    ) {
    }

    /**
     * Returns the partial indexer of a Magento indexer, or null if the index has none.
     *
     * The class of the partial indexer is configured in infrangible_indexpartial/indexer/<index code>.
     *
     * @param \Magento\Indexer\Model\Indexer $indexer
     *
     * @return Indexer|null
     * @throws UnexpectedValueException if the configured class is no partial indexer
     */
    public function getIndexer(\Magento\Indexer\Model\Indexer $indexer): ?Indexer
    {
        $className = $this->storeHelper->getStoreConfig(
            sprintf('infrangible_indexpartial/indexer/%s', $indexer->getId())
        );

        if (! is_string($className) || $className === '') {
            return null;
        }

        $model = $this->objectManager->create($className);

        if (! $model instanceof Indexer) {
            throw new UnexpectedValueException(
                sprintf('The class: %s of the index: %s is no partial indexer', $className, $indexer->getId())
            );
        }

        $model->setIndexer($indexer);

        return $model;
    }

    /**
     * Checks whether the index is one of the URL rewrites, which Magento updates without an indexer.
     *
     * @param string $code
     *
     * @return bool
     */
    public function isUrlRewriteIndex(string $code): bool
    {
        return in_array(
            $code,
            [static::PROCESS_CATALOG_URL_REWRITE_CATEGORY, static::PROCESS_CATALOG_URL_REWRITE_PRODUCT],
            true
        );
    }

    /**
     * Creates the indexer of the URL rewrites of categories or products.
     *
     * @param string $code PROCESS_CATALOG_URL_REWRITE_CATEGORY or PROCESS_CATALOG_URL_REWRITE_PRODUCT
     *
     * @return TransientIndexer
     * @throws InvalidArgumentException if the code is no URL rewrite index
     */
    public function createUrlRewriteIndexer(string $code): TransientIndexer
    {
        if (! $this->isUrlRewriteIndex($code)) {
            throw new InvalidArgumentException(sprintf('The index: %s has no URL rewrites', $code));
        }

        $indexer = $this->transientIndexerFactory->create();

        $indexer->setId($code);
        $actionClass = $code === static::PROCESS_CATALOG_URL_REWRITE_CATEGORY ?
            CategoryUrlRewrite::class : ProductUrlRewrite::class;

        $indexer->setData('action_class', $actionClass);

        return $indexer;
    }
}
