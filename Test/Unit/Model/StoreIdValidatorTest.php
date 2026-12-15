<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Model;

use Magebit\McpCmsTools\Model\StoreIdValidator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class StoreIdValidatorTest extends TestCase
{
    public function testEmptyListIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/at least one store view id/');

        $this->validator([0, 1])->validate([]);
    }

    public function testUnknownStoreIdIsNamed(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Store view 99 does not exist.');

        $this->validator([0, 1, 2])->validate([1, 99]);
    }

    public function testExistingIdsIncludingAllStoreViewsPass(): void
    {
        $this->validator([0, 1, 2])->validate([0, 2]);
        $this->addToAssertionCount(1);
    }

    /**
     * @param array<int, int> $existingIds
     * @return StoreIdValidator
     */
    private function validator(array $existingIds): StoreIdValidator
    {
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $stores = [];
        foreach ($existingIds as $id) {
            $stores[$id] = $this->createMock(StoreInterface::class);
        }
        $storeManager->method('getStores')->with(true)->willReturn($stores);
        return new StoreIdValidator($storeManager);
    }
}
