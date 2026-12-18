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
use Symfony\Bundle\MonologBundle\DependencyInjection\MonologExtension;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\ParameterBag\EnvPlaceholderParameterBag;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class MailerRecipientsTest extends TestCase
{
    private const FROM = 'from@example.org';
    private const SUBJECT = 'Alert';

    #[DataProvider('provideSymfonyMailerRecipients')]
    public function testSymfonyMailerRecipients(string|array $recipients, array $expected)
    {
        $container = new ContainerBuilder(new EnvPlaceholderParameterBag());
        (new MonologBundle())->build($container);
        $container->register('mailer.mailer', MailerInterface::class)->setSynthetic(true);
        (new MonologExtension())->load([['handlers' => ['mail' => [
            'type' => 'symfony_mailer',
            'from_email' => self::FROM,
            'to_email' => $recipients,
            'subject' => self::SUBJECT,
        ]]]], $container);
        $container->getDefinition('monolog.handler.mail')->setPublic(true);
        $container->compile();

        $class = 'MonologMailerRecipientsContainer_'.md5(uniqid('', true));
        eval('?>'.(new PhpDumper($container))->dump(['class' => $class]));

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(function (Email $email) use ($expected) {
            $this->assertSame(self::FROM, $email->getFrom()[0]->getAddress());
            $this->assertSame(self::SUBJECT, $email->getSubject());
            $this->assertSame($expected, array_map(static fn (Address $address) => $address->getAddress(), $email->getTo()));
        });

        $container = new $class();
        $container->set('mailer.mailer', $mailer);

        $previousEnv = $_ENV;
        try {
            $_ENV['MONOLOG_TEST_EMAIL'] = 'one@example.org';
            $_ENV['MONOLOG_TEST_RECIPIENTS'] = 'one@example.org,two@example.org';
            (new Logger('test', [$container->get('monolog.handler.mail')]))->error('Test message');
        } finally {
            $_ENV = $previousEnv;
        }
    }

    public static function provideSymfonyMailerRecipients(): iterable
    {
        yield 'literal address' => ['one@example.org', ['one@example.org']];
        yield 'literal list' => [['one@example.org', 'two@example.org'], ['one@example.org', 'two@example.org']];
        yield 'env var with a single address' => ['%env(MONOLOG_TEST_EMAIL)%', ['one@example.org']];

        if (self::supportsListValuedEnvPlaceholders()) {
            yield 'env var with a list of addresses' => ['%env(csv:MONOLOG_TEST_RECIPIENTS)%', ['one@example.org', 'two@example.org']];
        }
    }

    public function testNativeMailerRejectsListValuedEnvPlaceholders()
    {
        if (!self::supportsListValuedEnvPlaceholders()) {
            $this->markTestSkipped('Requires symfony/symfony#69762.');
        }

        $container = new ContainerBuilder(new EnvPlaceholderParameterBag());
        (new MonologBundle())->build($container);
        $container->registerExtension(new MonologExtension());
        $container->loadFromExtension('monolog', ['handlers' => ['mail' => [
            'type' => 'native_mailer',
            'from_email' => self::FROM,
            'to_email' => '%env(csv:MONOLOG_TEST_RECIPIENTS)%',
            'subject' => self::SUBJECT,
        ]]]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('env vars that resolve to a list of recipients require the "symfony_mailer" handler');

        $container->compile();
    }

    private static function supportsListValuedEnvPlaceholders(): bool
    {
        return method_exists(BaseNode::class, 'acceptsListPlaceholders');
    }
}
