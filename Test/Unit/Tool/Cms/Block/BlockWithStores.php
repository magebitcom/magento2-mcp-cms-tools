<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCmsTools\Test\Unit\Tool\Cms\Block;

use Magento\Cms\Model\Block;

/**
 * Block model with the magic setStores() written out, so a test can mock it on every PHPUnit version.
 */
class BlockWithStores extends Block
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
