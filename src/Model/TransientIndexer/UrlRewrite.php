<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model\TransientIndexer;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Attribute;
use Infrangible\Core\Helper\Database;
use Magento\CatalogUrlRewrite\Model\Map\DatabaseMapPool;
use Magento\CatalogUrlRewrite\Model\Map\DataCategoryUrlRewriteDatabaseMap;
use Magento\CatalogUrlRewrite\Model\Map\DataProductUrlRewriteDatabaseMap;
use Magento\Framework\Indexer\ActionInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\UrlRewrite\Model\Exception\UrlAlreadyExistsException;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Psr\Log\LoggerInterface;

/**
 * Rebuilds the URL rewrites of categories or products, and writes generated URL keys and paths into the attributes.
 * A URL path that is already taken by another entity gets a number appended ("-1" to "-10").
 */
abstract class UrlRewrite implements ActionInterface
{
    /** @var int */
    private const MAX_RETRIES = 10;

    /** @var list<int> categories whose cached URL rewrites are reset after indexing */
    private array $resetCategoryIds = [];

    /**
     * @param Variables $variables
     * @param Database $databaseHelper
     * @param Attribute $attributeHelper
     * @param LoggerInterface $logging
     * @param DatabaseMapPool $databaseMapPool
     * @param UrlPersistInterface $urlPersist
     */
    public function __construct(
        protected Variables $variables,
        protected Database $databaseHelper,
        protected Attribute $attributeHelper,
        protected LoggerInterface $logging,
        protected DatabaseMapPool $databaseMapPool,
        protected UrlPersistInterface $urlPersist
    ) {
    }

    /**
     * Rebuilds the URL rewrites of all entities.
     *
     * @return void
     * @throws Exception
     */
    public function executeFull(): void
    {
        $this->executeList($this->getAllEntityIds());
    }

    /**
     * Rebuilds the URL rewrites of the entities.
     *
     * @param array<int|string> $ids
     *
     * @return void
     * @throws Exception
     */
    public function executeList(array $ids): void
    {
        foreach (array_unique($ids) as $id) {
            $this->indexEntity($this->variables->intValue($id));
        }

        $this->resetDatabaseMapPool();
    }

    /**
     * Rebuilds the URL rewrites of the entity.
     *
     * @param int|string $id
     *
     * @return void
     * @throws Exception
     */
    public function executeRow($id): void
    {
        $this->executeList([$id]);
    }

    /**
     * Returns the IDs of all entities.
     *
     * @return array<int|string>
     * @throws Exception
     */
    abstract protected function getAllEntityIds(): array;

    /**
     * Rebuilds the URL rewrites of the entity in all of its stores.
     *
     * @param int $entityId
     *
     * @return void
     * @throws Exception
     */
    abstract protected function indexEntity(int $entityId): void;

    /**
     * Returns the URL path of the entity without number.
     *
     * @param AbstractModel $entity
     *
     * @return string
     * @throws Exception
     */
    abstract protected function getUrlPath(AbstractModel $entity): string;

    /**
     * Writes the URL rewrites of the entity with its current URL path.
     *
     * @param AbstractModel $entity
     *
     * @return void
     * @throws UrlAlreadyExistsException if a URL is taken by another entity
     * @throws Exception
     */
    abstract protected function replaceUrlRewrites(AbstractModel $entity): void;

    /**
     * Returns the code of the entity type, for example "catalog_product".
     *
     * @return string
     */
    abstract protected function getEntityTypeCode(): string;

    /**
     * Generates a missing URL key, rebuilds the URL rewrites and writes changed values into the store's attributes.
     *
     * @param AbstractModel $entity the entity, loaded in the store
     * @param int $storeId
     * @param string|null $generatedUrlKey the URL key generated from the name, used if the entity has none
     *
     * @return void
     * @throws Exception
     */
    protected function indexStoreEntity(AbstractModel $entity, int $storeId, ?string $generatedUrlKey): void
    {
        $entityId = $this->variables->intValue($entity->getId());

        if ($this->variables->isEmpty($entity->getData('url_key')) && $generatedUrlKey !== null) {
            $entity->setData('url_key', $generatedUrlKey);

            $this->updateAttribute($entityId, 'url_key', $storeId, $generatedUrlKey);
        }

        $urlPath = $entity->getData('url_path');
        $generatedUrlPath = $this->generateUrlRewrites($entity);

        if ($generatedUrlPath !== null && $generatedUrlPath !== $urlPath) {
            $this->updateAttribute($entityId, 'url_path', $storeId, $generatedUrlPath);
        }
    }

    /**
     * Writes the URL rewrites, with a number appended to the URL path while it is taken by another entity.
     *
     * @param AbstractModel $entity
     *
     * @return string|null the written URL path, null if no free URL path was found
     * @throws Exception
     */
    private function generateUrlRewrites(AbstractModel $entity): ?string
    {
        for ($retry = 0; $retry <= self::MAX_RETRIES; $retry++) {
            $this->logging->debug(
                sprintf(
                    'Generate url rewrite for entity of type: %s with id: %d in store with id: %d',
                    $this->getEntityTypeCode(),
                    $this->variables->intValue($entity->getId()),
                    $this->variables->intValue($entity->getData('store_id'))
                )
            );

            if ($retry > 0) {
                $entity->unsetData('url_path');
            }

            $urlPath = $this->getUrlPath($entity);

            if ($urlPath === '') {
                return null;
            }

            $urlPath = $retry > 0 ? sprintf('%s-%d', $urlPath, $retry) : $urlPath;

            $entity->setData('url_path', $urlPath);

            try {
                $this->replaceUrlRewrites($entity);

                return $urlPath;
            } catch (UrlAlreadyExistsException) {
                continue;
            }
        }

        $this->logging->warning(
            sprintf(
                'No free url path found for entity of type: %s with id: %d',
                $this->getEntityTypeCode(),
                $this->variables->intValue($entity->getId())
            )
        );

        return null;
    }

    /**
     * Writes the value of an attribute of an entity in a store, and an empty default value if there is none.
     *
     * Magento reads the values of a store only together with a default value.
     *
     * @param int $entityId
     * @param string $attributeCode
     * @param int $storeId
     * @param string $value
     *
     * @return void
     * @throws Exception
     */
    protected function updateAttribute(int $entityId, string $attributeCode, int $storeId, string $value): void
    {
        $this->logging->debug(
            sprintf(
                'Updating attribute with code: %s of entity of type: %s with id: %d in store with id: %d to value: %s',
                $attributeCode,
                $this->getEntityTypeCode(),
                $entityId,
                $storeId,
                $value
            )
        );

        $dbAdapter = $this->databaseHelper->getDefaultConnection();
        $attribute = $this->attributeHelper->getAttribute($this->getEntityTypeCode(), $attributeCode);
        $tableName = $attribute->getBackendTable();
        $attributeId = $this->variables->intValue($attribute->getId());

        if ($storeId > 0) {
            $defaultValueQuery = $dbAdapter->select()
                ->from($tableName, ['value'])
                ->where('attribute_id = ?', $attributeId)
                ->where('store_id = ?', 0)
                ->where('entity_id = ?', $entityId);

            if ($dbAdapter->fetchRow($defaultValueQuery) === false) {
                $dbAdapter->insertOnDuplicate(
                    $tableName,
                    ['attribute_id' => $attributeId, 'store_id' => 0, 'entity_id' => $entityId, 'value' => null],
                    ['value']
                );
            }
        }

        $dbAdapter->insertOnDuplicate(
            $tableName,
            ['attribute_id' => $attributeId, 'store_id' => $storeId, 'entity_id' => $entityId, 'value' => $value],
            ['value']
        );
    }

    /**
     * Notes categories whose cached URL rewrites are reset after indexing.
     *
     * @param array<int|string> $categoryIds
     *
     * @return void
     * @throws Exception
     */
    protected function addResetCategoryIds(array $categoryIds): void
    {
        foreach ($categoryIds as $categoryId) {
            $this->resetCategoryIds[] = $this->variables->intValue($categoryId);
        }
    }

    /**
     * Resets the cached URL rewrites of the noted categories, which Magento keeps during the request.
     *
     * @return void
     */
    private function resetDatabaseMapPool(): void
    {
        $categoryIds = array_values(array_unique($this->resetCategoryIds));

        $this->resetCategoryIds = [];

        if ($categoryIds === []) {
            return;
        }

        $this->logging->debug(
            sprintf('Resetting database map pool of categories with ids: %s', implode(',', $categoryIds))
        );

        foreach ($categoryIds as $categoryId) {
            $this->databaseMapPool->resetMap(DataCategoryUrlRewriteDatabaseMap::class, $categoryId);
            $this->databaseMapPool->resetMap(DataProductUrlRewriteDatabaseMap::class, $categoryId);
        }
    }
}
