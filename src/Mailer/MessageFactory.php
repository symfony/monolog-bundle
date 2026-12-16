<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MonologBundle\Mailer;

use Symfony\Component\Mime\Email;

/**
 * @internal
 */
final class MessageFactory
{
    public static function create(string $from, array $recipients, string $subject): Email
    {
        $email = (new Email())->from($from);
        foreach ($recipients as $recipient) {
            $email->addTo(...(\is_array($recipient) ? $recipient : [$recipient]));
        }

        return $email->subject($subject);
    }
}
