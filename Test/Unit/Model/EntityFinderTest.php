<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Model;

use Magebit\McpCmsTools\Model\EntityFinder;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockSearchResultsInterface;
use Magento\Cms\Api\Data\PageSearchResultsInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Block as BlockModel;
use Magento\Cms\Model\Page as PageModel;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EntityFinderTest extends TestCase
{
    /**
     * @var PageRepositoryInterface&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private PageRepositoryInterface&MockObject $pageRepository;

    /**
     * @var BlockRepositoryInterface&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private BlockRepositoryInterface&MockObject $blockRepository;

    /**
     * @var SearchCriteriaBuilder&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private SearchCriteriaBuilder&MockObject $criteriaBuilder;

    protected function setUp(): void
    {
        $this->pageRepository = $this->createMock(PageRepositoryInterface::class);
        $this->blockRepository = $this->createMock(BlockRepositoryInterface::class);
        $this->criteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $this->criteriaBuilder->method('addFilter')->willReturnSelf();
        $this->criteriaBuilder->method('create')->willReturn($this->createMock(SearchCriteriaInterface::class));
    }

    public function testIdentifierWithSingleMatchNeedsNoStoreId(): void
    {
        $this->pagesInDatabase([7 => [2]]);
        $page = $this->createMock(PageModel::class);
        $this->pageRepository->expects($this->once())->method('getById')->with(7)->willReturn($page);

        $this->assertSame($page, $this->finder()->pageFrom(['identifier' => 'home']));
    }

    public function testIdentifierWithSeveralMatchesListsThemInsteadOfPickingOne(): void
    {
        $this->pagesInDatabase([7 => [2], 9 => [3, 4]]);
        $this->pageRepository->expects($this->never())->method('getById');

        try {
            $this->finder()->pageFrom(['identifier' => 'home']);
            $this->fail('An ambiguous identifier must be refused.');
        } catch (LocalizedException $e) {
            $message = $e->getMessage();
            $this->assertStringContainsString('page 7 (store views: 2)', $message);
            $this->assertStringContainsString('page 9 (store views: 3, 4)', $message);
        }
    }

    public function testStoreIdZeroMeansEveryStoreView(): void
    {
        $this->pagesInDatabase([7 => [2], 9 => [3]]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/matches several CMS pages/');

        $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 0]);
    }

    public function testStoreIdPicksThePageAssignedToThatStoreView(): void
    {
        $this->pagesInDatabase([7 => [2], 9 => [3]]);
        $page = $this->createMock(PageModel::class);
        $this->pageRepository->expects($this->once())->method('getById')->with(9)->willReturn($page);

        $this->assertSame($page, $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 3]));
    }

    public function testStoreIdPrefersStoreSpecificOverAllStoreViews(): void
    {
        $this->pagesInDatabase([4 => [0], 9 => [3]]);
        $this->pageRepository->expects($this->once())->method('getById')->with(9)
            ->willReturn($this->createMock(PageModel::class));

        $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 3]);
    }

    public function testStoreIdFallsBackToAllStoreViewsPage(): void
    {
        $this->pagesInDatabase([4 => [0], 9 => [2]]);
        $this->pageRepository->expects($this->once())->method('getById')->with(4)
            ->willReturn($this->createMock(PageModel::class));

        $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 3]);
    }

    public function testStoreIdWithNoMatchIsNotFound(): void
    {
        $this->pagesInDatabase([9 => [2]]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('CMS page with identifier "home" not found in store view 3.');

        $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 3]);
    }

    public function testUnknownIdentifierIsNotFound(): void
    {
        $this->pagesInDatabase([]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('CMS page with identifier "nope" not found.');

        $this->finder()->pageFrom(['identifier' => 'nope']);
    }

    public function testIdentifierLookupDoesNotFilterOnActiveState(): void
    {
        $this->pagesInDatabase([7 => [2]]);
        $this->criteriaBuilder->expects($this->once())->method('addFilter')->with('identifier', 'home');
        $this->pageRepository->method('getById')->willReturn($this->createMock(PageModel::class));

        $this->finder()->pageFrom(['identifier' => 'home', 'store_id' => 2]);
    }

    public function testBlockIdentifierWithSeveralMatchesListsThem(): void
    {
        $this->blocksInDatabase([3 => [0], 15 => [1]]);
        $this->blockRepository->expects($this->never())->method('getById');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/block 3 \(store views: 0\); block 15 \(store views: 1\)/');

        $this->finder()->blockFrom(['identifier' => 'footer']);
    }

    public function testBlockStoreIdPicksTheBlockOfThatStoreView(): void
    {
        $this->blocksInDatabase([3 => [0], 15 => [1]]);
        $block = $this->createMock(BlockModel::class);
        $this->blockRepository->expects($this->once())->method('getById')->with('15')->willReturn($block);

        $this->assertSame($block, $this->finder()->blockFrom(['identifier' => 'footer', 'store_id' => 1]));
    }

    private function finder(): EntityFinder
    {
        return new EntityFinder($this->pageRepository, $this->blockRepository, $this->criteriaBuilder);
    }

    /**
     * @param array<int, array<int, int>> $pages Page id => store ids.
     * @return void
     */
    private function pagesInDatabase(array $pages): void
    {
        $items = [];
        foreach ($pages as $id => $stores) {
            $items[] = $this->entity(PageModel::class, $id, $stores);
        }
        $result = $this->createMock(PageSearchResultsInterface::class);
        $result->method('getItems')->willReturn($items);
        $this->pageRepository->method('getList')->willReturn($result);
    }

    /**
     * @param array<int, array<int, int>> $blocks Block id => store ids.
     * @return void
     */
    private function blocksInDatabase(array $blocks): void
    {
        $items = [];
        foreach ($blocks as $id => $stores) {
            $items[] = $this->entity(BlockModel::class, $id, $stores);
        }
        $result = $this->createMock(BlockSearchResultsInterface::class);
        $result->method('getItems')->willReturn($items);
        $this->blockRepository->method('getList')->willReturn($result);
    }

    /**
     * @param class-string<PageModel|BlockModel> $class
     * @param int $id
     * @param array<int, int> $stores
     * @return PageModel|BlockModel
     */
    private function entity(string $class, int $id, array $stores): PageModel|BlockModel
    {
        $entity = $this->getMockBuilder($class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getData'])
            ->getMock();
        $entity->method('getId')->willReturn((string) $id);
        $entity->method('getData')->willReturn(array_map('strval', $stores));
        return $entity;
    }
}
