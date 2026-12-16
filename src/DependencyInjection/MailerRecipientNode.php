<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MonologBundle\DependencyInjection;

use Symfony\Component\Config\Definition\ScalarNode;

/**
 * @internal
 */
final class MailerRecipientNode extends ScalarNode
{
    protected function getValidPlaceholderTypes(): array
    {
        return [...parent::getValidPlaceholderTypes(), 'array'];
    }

    protected function validateType(mixed $value): void
    {
        if (!$this->isHandlingPlaceholder() || !\is_array($value)) {
            parent::validateType($value);
        }
    }
}
