<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model\TransientIndexer;

use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Attribute;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Product as ProductHelper;
use Infrangible\Core\Helper\Stores;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogUrlRewrite\Model\Map\DatabaseMapPool;
use Magento\CatalogUrlRewrite\Model\ProductUrlPathGenerator;
use Magento\CatalogUrlRewrite\Model\ProductUrlRewriteGenerator;
use Magento\Framework\Model\AbstractModel;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Psr\Log\LoggerInterface;

/**
 * Rebuilds the URL rewrites of products in all store views of their websites in which they are visible.
 */
class ProductUrlRewrite extends UrlRewrite
{
    /**
     * @param Variables $variables
     * @param Database $databaseHelper
     * @param Attribute $attributeHelper
     * @param LoggerInterface $logging
     * @param DatabaseMapPool $databaseMapPool
     * @param UrlPersistInterface $urlPersist
     * @param Stores $storeHelper
     * @param ProductHelper $productHelper
     * @param ProductResource $productResource
     * @param ProductUrlRewriteGenerator $productUrlRewriteGenerator
     * @param ProductUrlPathGenerator $productUrlPathGenerator
     */
    public function __construct(
        Variables $variables,
        Database $databaseHelper,
        Attribute $attributeHelper,
        LoggerInterface $logging,
        DatabaseMapPool $databaseMapPool,
        UrlPersistInterface $urlPersist,
        protected Stores $storeHelper,
        protected ProductHelper $productHelper,
        protected ProductResource $productResource,
        protected ProductUrlRewriteGenerator $productUrlRewriteGenerator,
        protected ProductUrlPathGenerator $productUrlPathGenerator
    ) {
        parent::__construct($variables, $databaseHelper, $attributeHelper, $logging, $databaseMapPool, $urlPersist);
    }

    /**
     * Returns the IDs of all products.
     *
     * @return array<int|string>
     */
    protected function getAllEntityIds(): array
    {
        return $this->productHelper->getProductCollection()->getAllIds();
    }

    /**
     * Rebuilds the URL rewrites of the product in the store views of its websites.
     *
     * @param int $entityId
     *
     * @return void
     * @throws \Exception
     */
    protected function indexEntity(int $entityId): void
    {
        $websiteIds = $this->productResource->getWebsiteIdsByProductIds([$entityId])[$entityId] ?? [];

        foreach ($websiteIds as $websiteId) {
            foreach ($this->storeHelper->getWebsite($websiteId)->getStoreIds() as $storeId) {
                $storeId = $this->variables->intValue($storeId);
                $product = $this->productHelper->loadProduct($entityId, $storeId);

                if ($product->isVisibleInSiteVisibility()) {
                    $this->indexStoreEntity(
                        $product,
                        $storeId,
                        $this->productUrlPathGenerator->getUrlKey($product)
                    );
                }

                $this->addResetCategoryIds($product->getCategoryIds());
            }
        }
    }

    /**
     * Returns the URL path of the product without number.
     *
     * @param AbstractModel $entity
     *
     * @return string
     */
    protected function getUrlPath(AbstractModel $entity): string
    {
        return $entity instanceof Product ? $this->productUrlPathGenerator->getUrlPath($entity) : '';
    }

    /**
     * Writes the URL rewrites of the product with its current URL path.
     *
     * @param AbstractModel $entity
     *
     * @return void
     * @throws \Exception
     */
    protected function replaceUrlRewrites(AbstractModel $entity): void
    {
        if ($entity instanceof Product) {
            $this->urlPersist->replace($this->productUrlRewriteGenerator->generate($entity));
        }
    }

    /**
     * Returns the code of the entity type.
     *
     * @return string
     */
    protected function getEntityTypeCode(): string
    {
        return Product::ENTITY;
    }
}
