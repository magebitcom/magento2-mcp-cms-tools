<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Tool\Cms\Block;

use Magebit\McpCmsTools\Model\StoreIdValidator;
use Magebit\McpCmsTools\Tool\Cms\Block\BlockCreate;
use Magebit\McpCmsTools\Tool\Cms\Block\BlockFieldApplier;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterfaceFactory;
use Magento\Cms\Model\Block as BlockModel;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BlockCreateTest extends TestCase
{
    /**
     * @var BlockRepositoryInterface&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private BlockRepositoryInterface&MockObject $blockRepository;

    /**
     * @var BlockInterfaceFactory&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private BlockInterfaceFactory&MockObject $blockFactory;

    /**
     * @var StoreIdValidator&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private StoreIdValidator&MockObject $storeIdValidator;

    protected function setUp(): void
    {
        $this->blockRepository = $this->createMock(BlockRepositoryInterface::class);
        $this->blockFactory = $this->createMock(BlockInterfaceFactory::class);
        $this->storeIdValidator = $this->createMock(StoreIdValidator::class);
    }

    public function testStoresAreAlsoSetAsStoreIdForTheDuplicateCheck(): void
    {
        $block = $this->blockModel();
        $this->blockFactory->method('create')->willReturn($block);
        $this->storeIdValidator->expects($this->once())->method('validate')->with([3]);
        $block->expects($this->once())->method('setStores')->with([3]);
        $block->expects($this->once())->method('setStoreId')->with([3]);
        $this->blockRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'footer', 'title' => 'Footer', 'stores' => [3]]);
    }

    public function testOmittedStoresDefaultToAllStoreViews(): void
    {
        $block = $this->blockModel();
        $this->blockFactory->method('create')->willReturn($block);
        $block->expects($this->once())->method('setStores')->with([0]);
        $block->expects($this->once())->method('setStoreId')->with([0]);
        $this->blockRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'footer', 'title' => 'Footer']);
    }

    public function testOmittedIsActiveDefaultsToTrueAndResponseShowsIt(): void
    {
        $block = $this->blockModel();
        $block->expects($this->once())->method('setIsActive')->with(true);
        $block->method('isActive')->willReturn(true);
        $this->blockFactory->method('create')->willReturn($block);
        $this->blockRepository->method('save')->willReturnArgument(0);

        $result = $this->tool()->execute(['identifier' => 'footer', 'title' => 'Footer']);

        $text = $result->getContent()[0]['text'] ?? '';
        $this->assertIsString($text);
        $payload = json_decode($text, true);
        $this->assertIsArray($payload);
        $this->assertTrue($payload['is_active']);
    }

    public function testExplicitFalseIsActiveIsKept(): void
    {
        $block = $this->blockModel();
        $block->expects($this->once())->method('setIsActive')->with(false);
        $this->blockFactory->method('create')->willReturn($block);
        $this->blockRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'footer', 'title' => 'Footer', 'is_active' => false]);
    }

    public function testInvalidStoresAreRefusedBeforeSaving(): void
    {
        $this->blockFactory->method('create')->willReturn($this->blockModel());
        $this->storeIdValidator->method('validate')
            ->willThrowException(new LocalizedException(__('Store view 99 does not exist.')));
        $this->blockRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Store view 99 does not exist.');

        $this->tool()->execute(['identifier' => 'footer', 'title' => 'Footer', 'stores' => [99]]);
    }

    private function tool(): BlockCreate
    {
        return new BlockCreate(
            $this->blockRepository,
            $this->blockFactory,
            new BlockFieldApplier(),
            $this->storeIdValidator
        );
    }

    /**
     * @return BlockModel&MockObject
     */
    private function blockModel(): BlockModel&MockObject
    {
        // The store setters are magic on AbstractModel; BlockWithStores writes them out so they can be mocked.
        return $this->getMockBuilder(BlockWithStores::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'setIdentifier', 'setTitle', 'setIsActive',
                'getId', 'getIdentifier', 'getTitle', 'isActive',
                'setStores', 'setStoreId',
            ])
            ->getMock();
    }
}
