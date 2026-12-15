<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Tool\Cms\Page;

use Magebit\McpCmsTools\Model\StoreIdValidator;
use Magebit\McpCmsTools\Tool\Cms\Page\PageCreate;
use Magebit\McpCmsTools\Tool\Cms\Page\PageFieldApplier;
use Magento\Cms\Api\Data\PageInterfaceFactory;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page as PageModel;
use Magento\Cms\Model\Page\Authorization as PageAuthorization;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PageCreateTest extends TestCase
{
    /**
     * @var PageRepositoryInterface&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private PageRepositoryInterface&MockObject $pageRepository;

    /**
     * @var PageInterfaceFactory&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private PageInterfaceFactory&MockObject $pageFactory;

    /**
     * @var StoreIdValidator&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private StoreIdValidator&MockObject $storeIdValidator;

    /**
     * @var ScopeConfigInterface&MockObject
     */
    // phpcs:ignore Magento2.Commenting.ClassPropertyPHPDocFormatting
    private ScopeConfigInterface&MockObject $scopeConfig;

    protected function setUp(): void
    {
        $this->pageRepository = $this->createMock(PageRepositoryInterface::class);
        $this->pageFactory = $this->createMock(PageInterfaceFactory::class);
        $this->storeIdValidator = $this->createMock(StoreIdValidator::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->method('getValue')
            ->with('web/default_layouts/default_cms_layout')
            ->willReturn('cms-full-width');
    }

    public function testOmittedIsActiveDefaultsToTrueAndResponseShowsIt(): void
    {
        $page = $this->pageModel();
        $page->expects($this->once())->method('setIsActive')->with(true);
        $this->pageFactory->method('create')->willReturn($page);
        $this->pageRepository->method('save')->willReturnArgument(0);
        $page->method('isActive')->willReturn(true);

        $result = $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New']);

        $text = $result->getContent()[0]['text'] ?? '';
        $this->assertIsString($text);
        $payload = json_decode($text, true);
        $this->assertIsArray($payload);
        $this->assertTrue($payload['is_active']);
    }

    public function testExplicitFalseIsActiveIsKept(): void
    {
        $page = $this->pageModel();
        $page->expects($this->once())->method('setIsActive')->with(false);
        $this->pageFactory->method('create')->willReturn($page);
        $this->pageRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New', 'is_active' => false]);
    }

    public function testOmittedPageLayoutUsesConfiguredDefault(): void
    {
        $page = $this->pageModel();
        $page->expects($this->once())->method('setPageLayout')->with('cms-full-width');
        $this->pageFactory->method('create')->willReturn($page);
        $this->pageRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New']);
    }

    public function testGivenPageLayoutIsNotReplacedByDefault(): void
    {
        $page = $this->pageModel();
        $page->expects($this->once())->method('setPageLayout')->with('1column');
        $this->pageFactory->method('create')->willReturn($page);
        $this->pageRepository->method('save')->willReturnArgument(0);

        $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New', 'page_layout' => '1column']);
    }

    public function testInvalidStoresAreRefusedBeforeSaving(): void
    {
        $this->pageFactory->method('create')->willReturn($this->pageModel());
        $this->storeIdValidator->method('validate')
            ->willThrowException(new LocalizedException(__('Store view 99 does not exist.')));
        $this->pageRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Store view 99 does not exist.');

        $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New', 'stores' => [99]]);
    }

    public function testOmittedStoresDefaultToAllStoreViews(): void
    {
        $page = $this->pageModel();
        $page->expects($this->once())->method('setStores')->with([0]);
        $this->pageFactory->method('create')->willReturn($page);
        $this->pageRepository->method('save')->willReturnArgument(0);
        $this->storeIdValidator->expects($this->never())->method('validate');

        $this->tool()->execute(['identifier' => 'new-page', 'title' => 'New']);
    }

    private function tool(): PageCreate
    {
        return new PageCreate(
            $this->pageRepository,
            $this->pageFactory,
            new PageFieldApplier(),
            $this->createMock(PageAuthorization::class),
            $this->storeIdValidator,
            $this->scopeConfig
        );
    }

    /**
     * @return PageModel&MockObject
     */
    private function pageModel(): PageModel&MockObject
    {
        // setStores is magic on AbstractModel; PageWithStores writes it out so it can be mocked.
        return $this->getMockBuilder(PageWithStores::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'setIdentifier', 'setTitle', 'setIsActive', 'setPageLayout',
                'getId', 'getIdentifier', 'getTitle', 'isActive',
                'setStores',
            ])
            ->getMock();
    }
}
