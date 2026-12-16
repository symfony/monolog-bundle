<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MonologBundle\Tests\DependencyInjection;

use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MonologBundle\DependencyInjection\Configuration;
use Symfony\Bundle\MonologBundle\DependencyInjection\MonologExtension;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Component\Config\Definition\Exception\InvalidTypeException;
use Symfony\Component\Config\Definition\ScalarNode;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class MailerRecipientsTest extends TestCase
{
    public function testRecipientSchema()
    {
        $root = (new Configuration())->getConfigTreeBuilder()->buildTree();
        $handler = $root->getChildren()['handlers']->getPrototype();

        $this->assertInstanceOf(ScalarNode::class, $handler->getChildren()['to_email']->getPrototype());
    }

    #[DataProvider('provideSymfonyMailerRecipients')]
    public function testSymfonyMailerRecipients(string|array $recipients, string $env, array $expected, string|array $additionalRecipients = [])
    {
        $builder = $this->getContainerBuilder('symfony_mailer', $recipients);
        if ($additionalRecipients) {
            $builder->loadFromExtension('monolog', ['handlers' => ['mail' => ['to_email' => $additionalRecipients]]]);
        }
        $builder->compile();

        $class = uniqid('MonologMailerContainer');
        eval('?>'.(new PhpDumper($builder))->dump(['class' => $class]));
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(function (Email $email) use ($expected) {
            $this->assertSame($expected, array_map(static fn (Address $address) => $address->getAddress(), $email->getTo()));
        });

        $container = new $class();
        $container->set('mailer.mailer', $mailer);
        $previousEnv = $_ENV;
        try {
            $_ENV['MONOLOG_TEST_RECIPIENTS'] = $env;
            (new Logger('test', [$container->get('test.handler')]))->error('Test message');
        } finally {
            $_ENV = $previousEnv;
        }
    }

    public static function provideSymfonyMailerRecipients(): array
    {
        $addresses = ['one@example.org', 'two@example.org'];

        return [
            'literal address' => [$addresses[0], '', [$addresses[0]]],
            'literal list' => [$addresses, '', $addresses],
            'scalar env' => ['%env(MONOLOG_TEST_RECIPIENTS)%', $addresses[0], [$addresses[0]]],
            'scalar env in a list' => [[$addresses[0], '%env(MONOLOG_TEST_RECIPIENTS)%'], $addresses[1], $addresses],
            'CSV env' => ['%env(csv:MONOLOG_TEST_RECIPIENTS)%', implode(',', $addresses), $addresses],
            'JSON env' => ['%env(json:MONOLOG_TEST_RECIPIENTS)%', json_encode($addresses), $addresses],
            'merged literal and CSV' => ['first@example.org', implode(',', $addresses), ['first@example.org', ...$addresses], '%env(csv:MONOLOG_TEST_RECIPIENTS)%'],
            'merged CSV and literal' => ['%env(csv:MONOLOG_TEST_RECIPIENTS)%', implode(',', $addresses), [...$addresses, 'three@example.org'], ['three@example.org']],
        ];
    }

    #[DataProvider('provideInvalidRecipients')]
    public function testInvalidRecipients(string $type, string|array $recipients)
    {
        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessage('monolog.handlers.mail.to_email.0');

        $this->getContainerBuilder($type, $recipients)->compile();
    }

    public static function provideInvalidRecipients(): array
    {
        return [
            'nested literal list' => ['symfony_mailer', [['one@example.org']]],
            'array env inside a list' => ['symfony_mailer', ['%env(csv:MONOLOG_TEST_RECIPIENTS)%']],
            'array env for native mailer' => ['native_mailer', '%env(csv:MONOLOG_TEST_RECIPIENTS)%'],
        ];
    }

    public function testSameListEnvOnDifferentHandlers()
    {
        $env = '%env(csv:MONOLOG_TEST_RECIPIENTS)%';
        $builder = $this->getContainerBuilder('symfony_mailer', $env);
        $builder->loadFromExtension('monolog', ['handlers' => ['other' => [
            'type' => 'native_mailer',
            'from_email' => 'from@example.org',
            'subject' => 'Error',
        ]]]);
        $builder->loadFromExtension('monolog', ['handlers' => ['other' => ['to_email' => $env]]]);

        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessage('monolog.handlers.other.to_email.0');
        $builder->compile();
    }

    private function getContainerBuilder(string $type, string|array $recipients): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        (new MonologBundle())->build($builder);
        $builder->registerExtension(new MonologExtension());
        $builder->register('mailer.mailer', MailerInterface::class)->setSynthetic(true)->setPublic(true);
        $builder->setAlias('test.handler', 'monolog.handler.mail')->setPublic(true);
        $builder->loadFromExtension('monolog', ['handlers' => ['mail' => [
            'type' => $type,
            'from_email' => 'from@example.org',
            'to_email' => $recipients,
            'subject' => 'Error',
        ]]]);

        return $builder;
    }
}
