<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Checks the `stores` argument of the CMS write tools before it reaches the
 * database, where an empty list or an unknown id ends in a silent fallback
 * to the current store or a foreign key error.
 */
class StoreIdValidator
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array $storeIds
     * @phpstan-param array<int, int> $storeIds
     * @return void
     * @throws LocalizedException
     */
    public function validate(array $storeIds): void
    {
        if ($storeIds === []) {
            throw new LocalizedException(
                __('`stores` needs at least one store view id. Use [0] for All Store Views.')
            );
        }

        $known = array_map('intval', array_keys($this->storeManager->getStores(true)));
        $unknown = array_values(array_diff($storeIds, $known));
        if ($unknown !== []) {
            throw new LocalizedException(
                __('Store view %1 does not exist.', implode(', ', $unknown))
            );
        }
    }
}
