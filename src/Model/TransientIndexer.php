<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\IndexPartial\Model;

use Magento\Framework\Indexer\ActionInterface;
use Magento\Indexer\Model\Indexer;

/**
 * An indexer that exists only at runtime and is not registered in indexer.xml (the URL rewrites of categories and
 * products): it runs its action directly, without state and change log.
 */
class TransientIndexer extends Indexer
{
    /**
     * Returns the action that updates the entities.
     *
     * @return ActionInterface
     */
    public function getAction(): ActionInterface
    {
        return $this->getActionInstance();
    }

    /**
     * Updates the entity.
     *
     * @param int $id
     *
     * @return void
     */
    public function reindexRow($id): void
    {
        $this->getActionInstance()->executeRow($id);
    }

    /**
     * Updates the entities.
     *
     * @param int[] $ids
     *
     * @return void
     */
    public function reindexList($ids): void
    {
        $this->getActionInstance()->executeList($ids);
    }

    /**
     * Updates all entities.
     *
     * @return void
     */
    public function reindexAll(): void
    {
        $this->getActionInstance()->executeFull();
    }

    /**
     * The indexer has no change log, so it always runs at once.
     *
     * @return bool
     */
    public function isScheduled(): bool
    {
        return false;
    }
}
