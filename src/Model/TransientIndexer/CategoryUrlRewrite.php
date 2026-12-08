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
use Infrangible\Core\Helper\Category as CategoryHelper;
use Infrangible\Core\Helper\Database;
use Infrangible\Core\Helper\Stores;
use Magento\Catalog\Model\Category;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\CatalogUrlRewrite\Model\CategoryUrlRewriteGenerator;
use Magento\CatalogUrlRewrite\Model\Map\DatabaseMapPool;
use Magento\CatalogUrlRewrite\Observer\UrlRewriteHandler;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\AbstractModel;
use Magento\Store\Model\Store;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Psr\Log\LoggerInterface;

/**
 * Rebuilds the URL rewrites of categories and of the products in them, in all store views of the category, except
 * for the root categories, which have no URL.
 */
class CategoryUrlRewrite extends UrlRewrite
{
    /** @var int the URL rewrites are written in parts of this size */
    private const BUNCH_SIZE = 10000;

    /** @var int categories below this level are the root categories */
    private const MIN_LEVEL = 2;

    /**
     * @param Variables $variables
     * @param Database $databaseHelper
     * @param Attribute $attributeHelper
     * @param LoggerInterface $logging
     * @param DatabaseMapPool $databaseMapPool
     * @param UrlPersistInterface $urlPersist
     * @param Stores $storeHelper
     * @param CategoryHelper $categoryHelper
     * @param CategoryUrlRewriteGenerator $categoryUrlRewriteGenerator
     * @param CategoryUrlPathGenerator $categoryUrlPathGenerator
     * @param UrlRewriteHandler $urlRewriteHandler
     */
    public function __construct(
        Variables $variables,
        Database $databaseHelper,
        Attribute $attributeHelper,
        LoggerInterface $logging,
        DatabaseMapPool $databaseMapPool,
        UrlPersistInterface $urlPersist,
        protected Stores $storeHelper,
        protected CategoryHelper $categoryHelper,
        protected CategoryUrlRewriteGenerator $categoryUrlRewriteGenerator,
        protected CategoryUrlPathGenerator $categoryUrlPathGenerator,
        protected UrlRewriteHandler $urlRewriteHandler
    ) {
        parent::__construct($variables, $databaseHelper, $attributeHelper, $logging, $databaseMapPool, $urlPersist);
    }

    /**
     * Returns the IDs of all categories.
     *
     * @return array<int|string>
     */
    protected function getAllEntityIds(): array
    {
        return $this->categoryHelper->getCategoryCollection()->getAllIds();
    }

    /**
     * Rebuilds the URL rewrites of the category in its store views.
     *
     * @param int $entityId
     *
     * @return void
     * @throws \Exception
     */
    protected function indexEntity(int $entityId): void
    {
        $category = $this->categoryHelper->loadCategory($entityId);

        // without a store, the store views of the category would include the current store, also if its root
        // category is another one
        $category->setStoreId(Store::DEFAULT_STORE_ID);

        if ($this->variables->intValue($category->getLevel()) >= self::MIN_LEVEL) {
            foreach ($category->getStoreIds() as $storeId) {
                $storeId = $this->variables->intValue($storeId);

                if ($storeId === 0) {
                    continue;
                }

                $storeCategory = $this->categoryHelper->loadCategory($entityId, $storeId);

                $this->indexStoreEntity(
                    $storeCategory,
                    $storeId,
                    $this->categoryUrlPathGenerator->getUrlKey($storeCategory)
                );
            }
        }

        $this->addResetCategoryIds([$entityId]);
    }

    /**
     * Returns the URL path of the category without number.
     *
     * @param AbstractModel $entity
     *
     * @return string
     * @throws NoSuchEntityException if the parent category does not exist
     */
    protected function getUrlPath(AbstractModel $entity): string
    {
        return $entity instanceof Category ? $this->categoryUrlPathGenerator->getUrlPath($entity) : '';
    }

    /**
     * Writes the URL rewrites of the category and of the products in it with its current URL path.
     *
     * @param AbstractModel $entity
     *
     * @return void
     * @throws \Exception
     */
    protected function replaceUrlRewrites(AbstractModel $entity): void
    {
        if (! $entity instanceof Category) {
            return;
        }

        $rootCategoryId = $this->variables->intValue(
            $this->storeHelper->getStore($this->variables->intValue($entity->getStoreId()))->getRootCategoryId()
        );

        $urlRewrites = array_merge(
            $this->categoryUrlRewriteGenerator->generate($entity, true, $rootCategoryId),
            $this->urlRewriteHandler->generateProductUrlRewrites($entity)
        );

        foreach (array_chunk($urlRewrites, self::BUNCH_SIZE) as $urlRewriteBunch) {
            $this->urlPersist->replace($urlRewriteBunch);
        }
    }

    /**
     * Returns the code of the entity type.
     *
     * @return string
     */
    protected function getEntityTypeCode(): string
    {
        return Category::ENTITY;
    }
}
