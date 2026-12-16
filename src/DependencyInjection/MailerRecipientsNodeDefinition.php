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

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\PrototypedArrayNode;

/**
 * @internal
 */
final class MailerRecipientsNodeDefinition extends ArrayNodeDefinition
{
    private PrototypedArrayNode $scalarList;

    public function __construct()
    {
        parent::__construct('to_email');

        $this->scalarPrototype()->end()
            ->beforeNormalization()->ifArray()->then($this->validateScalarList(...))->end()
            ->beforeNormalization()->ifString()->then(static fn ($value) => [$value])->end();
    }

    protected function createNode(): NodeInterface
    {
        // Keep the scalar prototype for explicit lists and handlers that accept only individual recipients.
        $this->scalarList = parent::createNode();
        $node = clone $this->scalarList;
        $node->setPrototype(new MailerRecipientNode(null, $node, $this->pathSeparator));

        return $node;
    }

    public function validateScalarList(array $recipients): array
    {
        return $this->scalarList->finalize($recipients);
    }
}
