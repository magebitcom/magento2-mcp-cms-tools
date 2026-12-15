<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Tool\Cms\Page;

use Magento\Cms\Model\Page;

/**
 * Page model with the magic setStores() written out, so a test can mock it on every PHPUnit version.
 */
class PageWithStores extends Page
{
    /**
     * @param array<int, int|string> $stores
     * @return $this
     */
    public function setStores(array $stores): self
    {
        return $this->setData('stores', $stores);
    }
}
