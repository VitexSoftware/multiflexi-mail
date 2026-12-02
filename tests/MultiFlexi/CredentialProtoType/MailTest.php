<?php

declare(strict_types=1);

/**
 * This file is part of the MultiFlexi package
 *
 * https://multiflexi.eu/
 *
 * (c) Vítězslav Dvořák <http://vitexsoftware.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Test\MultiFlexi\CredentialProtoType;

use MultiFlexi\CredentialProtoType\Mail;
use PHPUnit\Framework\TestCase;

class MailTest extends TestCase
{
    public function testName(): void
    {
        $this->assertNotEmpty((new Mail())->name());
    }

    public function testDescription(): void
    {
        $this->assertNotEmpty((new Mail())->description());
    }

    public function testUuid(): void
    {
        $uuid = (new Mail())->uuid();
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $uuid,
        );
    }

    public function testLogo(): void
    {
        $this->assertSame('Mail.svg', (new Mail())->logo());
    }

    /**
     * @return array<string, array{0: string, 1: \MultiFlexi\CredentialState}>
     */
    public static function offlineDsnProvider(): array
    {
        return [
            'empty' => ['', \MultiFlexi\CredentialState::Misconfigured],
            'unparsable' => ['not a dsn', \MultiFlexi\CredentialState::Misconfigured],
            'sendmail' => ['sendmail://default', \MultiFlexi\CredentialState::Available],
            'ip literal' => ['smtp://192.0.2.1:25', \MultiFlexi\CredentialState::Available],
        ];
    }

    /**
     * The check must stay offline: it never opens a connection to the mail
     * server (Redmine spoje#20887), so these cases need no network at all.
     *
     * @dataProvider offlineDsnProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('offlineDsnProvider')]
    public function testCheckAvailabilityIsOffline(string $dsn, \MultiFlexi\CredentialState $expected): void
    {
        $mail = new Mail();
        $mail->fieldsInternal()->getFieldByCode('MAIL_DSN')->setValue($dsn);

        $this->assertSame($expected, $mail->checkAvailability()->state);
    }

    public function testCheckAvailabilityDoesNotOpenSockets(): void
    {
        $source = (string) file_get_contents((new \ReflectionClass(Mail::class))->getFileName());

        $this->assertDoesNotMatchRegularExpression('/\b(fsockopen|stream_socket_client|socket_connect)\s*\(/', $source);
    }
}
