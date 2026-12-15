<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Model;

use Magebit\McpCmsTools\Api\EntityFinderInterface;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Default {@see EntityFinderInterface} implementation.
 *
 * Identifier lookups list every page or block with that identifier, active or
 * not, because Magento's own identifier loaders apply storefront rules
 * (active only, any store when the store id is 0) that make an admin tool act
 * on the wrong row.
 */
class EntityFinder implements EntityFinderInterface
{
    /**
     * @param PageRepositoryInterface $pageRepository
     * @param BlockRepositoryInterface $blockRepository
     * @param SearchCriteriaBuilder $criteriaBuilder
     */
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly BlockRepositoryInterface $blockRepository,
        private readonly SearchCriteriaBuilder $criteriaBuilder
    ) {
    }

    /**
     * @inheritDoc
     */
    public function pageFrom(array $args): PageInterface
    {
        $id = $this->pickNumeric($args, ['id', 'page_id']);
        $identifier = $this->pickString($args, ['identifier']);
        $this->requireOneOf($id, $identifier, 'id/page_id', 'identifier');

        if ($id !== null) {
            try {
                return $this->pageRepository->getById($id);
            } catch (NoSuchEntityException $e) {
                throw new LocalizedException(__('CMS page %1 not found.', $id), $e);
            }
        }

        $criteria = $this->criteriaBuilder
            ->addFilter('identifier', (string) $identifier)
            ->create();
        $candidates = [];
        foreach ($this->pageRepository->getList($criteria)->getItems() as $item) {
            $candidates[(int) $item->getId()] = $this->storeIdsOf($item);
        }
        $pageId = $this->pickCandidate('page', (string) $identifier, $this->resolveStoreId($args), $candidates);

        try {
            return $this->pageRepository->getById($pageId);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('CMS page %1 not found.', $pageId), $e);
        }
    }

    /**
     * @inheritDoc
     */
    public function blockFrom(array $args): BlockInterface
    {
        $id = $this->pickNumeric($args, ['id', 'block_id']);
        $identifier = $this->pickString($args, ['identifier']);
        $this->requireOneOf($id, $identifier, 'id/block_id', 'identifier');

        if ($id !== null) {
            try {
                return $this->blockRepository->getById((string) $id);
            } catch (NoSuchEntityException $e) {
                throw new LocalizedException(__('CMS block %1 not found.', $id), $e);
            }
        }

        $criteria = $this->criteriaBuilder
            ->addFilter('identifier', (string) $identifier)
            ->create();
        $candidates = [];
        foreach ($this->blockRepository->getList($criteria)->getItems() as $item) {
            $candidates[(int) $item->getId()] = $this->storeIdsOf($item);
        }
        $blockId = $this->pickCandidate('block', (string) $identifier, $this->resolveStoreId($args), $candidates);

        try {
            return $this->blockRepository->getById((string) $blockId);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('CMS block %1 not found.', $blockId), $e);
        }
    }

    /**
     * Without a store id (or with 0) every match counts. With a store id the
     * entities assigned to that store view win, and entities assigned to "All
     * Store Views" (0) are used only when none is assigned to it, the way the
     * storefront resolves an identifier.
     *
     * @param string $kind
     * @param string $identifier
     * @param int $storeId
     * @param array $candidates
     * @phpstan-param array<int, array<int, int>> $candidates Entity id => assigned store ids.
     * @return int
     * @throws LocalizedException
     */
    private function pickCandidate(string $kind, string $identifier, int $storeId, array $candidates): int
    {
        $matches = $candidates;
        if ($storeId > 0) {
            $matches = array_filter($candidates, static fn (array $stores): bool => in_array($storeId, $stores, true));
            if ($matches === []) {
                $matches = array_filter($candidates, static fn (array $stores): bool => in_array(0, $stores, true));
            }
        }

        if ($matches === []) {
            throw new LocalizedException(
                $storeId > 0
                    ? __('CMS %1 with identifier "%2" not found in store view %3.', $kind, $identifier, $storeId)
                    : __('CMS %1 with identifier "%2" not found.', $kind, $identifier)
            );
        }
        if (count($matches) > 1) {
            $list = [];
            foreach ($matches as $entityId => $stores) {
                $list[] = sprintf(
                    '%s %d (store views: %s)',
                    $kind,
                    $entityId,
                    $stores === [] ? 'none' : implode(', ', $stores)
                );
            }
            throw new LocalizedException(
                __(
                    'The identifier "%1" matches several CMS %2s: %3. Call again with `id`'
                    . ' set to one of them.',
                    $identifier,
                    $kind,
                    implode('; ', $list)
                )
            );
        }

        return array_key_first($matches);
    }

    /**
     * @param PageInterface|BlockInterface $entity
     * @return array<int, int>
     */
    private function storeIdsOf(PageInterface|BlockInterface $entity): array
    {
        $raw = $entity instanceof DataObject ? $entity->getData('store_id') : null;
        if ($raw === null || $raw === '') {
            return [];
        }
        $ids = array_filter((array) $raw, 'is_numeric');
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @return int
     */
    private function resolveStoreId(array $args): int
    {
        if (array_key_exists('store_id', $args)) {
            $raw = $args['store_id'];
            if (is_int($raw) && $raw >= 0) {
                return $raw;
            }
            if (is_string($raw) && ctype_digit($raw)) {
                return (int) $raw;
            }
        }
        return 0;
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @param array $candidates
     * @phpstan-param array<int, string> $candidates
     * @return int|null
     */
    private function pickNumeric(array $args, array $candidates): ?int
    {
        foreach ($candidates as $key) {
            if (!array_key_exists($key, $args)) {
                continue;
            }
            $value = $args[$key];
            if (is_int($value) && $value > 0) {
                return $value;
            }
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                return (int) $value;
            }
        }
        return null;
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @param array $candidates
     * @phpstan-param array<int, string> $candidates
     * @return string|null
     */
    private function pickString(array $args, array $candidates): ?string
    {
        foreach ($candidates as $key) {
            if (!array_key_exists($key, $args)) {
                continue;
            }
            $value = $args[$key];
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        return null;
    }

    /**
     * @param int|null $id
     * @param string|null $identifier
     * @param string $idLabel
     * @param string $identifierLabel
     * @return void
     * @throws LocalizedException
     */
    private function requireOneOf(
        ?int $id,
        ?string $identifier,
        string $idLabel,
        string $identifierLabel
    ): void {
        if ($id === null && $identifier === null) {
            throw new LocalizedException(
                __('One of "%1" or "%2" is required.', $idLabel, $identifierLabel)
            );
        }
        if ($id !== null && $identifier !== null) {
            throw new LocalizedException(
                __('Provide either "%1" or "%2", not both.', $idLabel, $identifierLabel)
            );
        }
    }
}
