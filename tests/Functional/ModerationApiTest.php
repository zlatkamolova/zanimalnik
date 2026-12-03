<?php

namespace App\Tests\Functional;

use App\Certificate\CertificateStatus;
use App\Entity\Certificate;
use App\Tests\Support\WebDatabaseTestCase;

/**
 * The two addresses of the certificate check: GET /api/moderation/pending and POST /api/moderation/verdicts.
 * Its answers are advice for the administrator; they never hide a certificate.
 */
final class ModerationApiTest extends WebDatabaseTestCase
{
    private const PENDING = '/api/moderation/pending';
    private const VERDICTS = '/api/moderation/verdicts';
    /** The same value as MODERATION_TOKEN in .env.test. */
    private const TOKEN = 't3st-moderation-token';
    private const IP = '203.0.113.7';

    protected function setUp(): void
    {
        parent::setUp();
        // failed attempts are counted per address and remembered between tests
        static::getContainer()->get('limiter.moderation_auth')->create(self::IP)->reset();
    }

    /** @param array<string, string> $server */
    private function get(string $url = self::PENDING, ?string $token = self::TOKEN, array $server = []): void
    {
        $this->client->request('GET', $url, [], [], $server + $this->headers($token));
    }

    private function send(mixed $body, ?string $token = self::TOKEN): void
    {
        $this->client->request('POST', self::VERDICTS, [], [], $this->headers($token) + ['CONTENT_TYPE' => 'application/json'], \is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string> */
    private function headers(?string $token): array
    {
        return ['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => 'zanimalnik-moderator/1.0'] + (null === $token ? [] : ['HTTP_X_MODERATION_TOKEN' => $token]);
    }

    /** @return array<string, mixed> */
    private function answer(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function certificate(string $name, CertificateStatus $status = CertificateStatus::Pending): Certificate
    {
        $certificate = new Certificate($name, 'Действие на '.$name.'.', new \DateTimeImmutable('2026-12-02 10:00'));
        $this->em->persist($certificate);
        $this->em->flush();
        if (CertificateStatus::Pending !== $status) {
            // already answered by the check
            $this->em->getRepository(Certificate::class)->applyVerdict($certificate->getId(), $status, null, new \DateTimeImmutable('2026-12-02 12:00'));
            $this->em->refresh($certificate);
        }

        return $certificate;
    }

    private function reload(Certificate $certificate): Certificate
    {
        $this->em->clear();

        return $this->em->find(Certificate::class, $certificate->getId());
    }

    public function testWithoutTheTokenEveryRequestGetsABare401(): void
    {
        $this->certificate('Мила');

        // (nine attempts in all: one fewer than the limit for failed attempts from one address)
        foreach ([null, '', 'wrong', self::TOKEN.'x'] as $token) {
            $this->get(token: $token);
            self::assertResponseStatusCodeSame(401);
            self::assertStringNotContainsString('Мила', (string) $this->client->getResponse()->getContent());

            $this->send(['verdicts' => []], $token);
            self::assertResponseStatusCodeSame(401);
        }

        // the "Authorization" header is not the way in
        $this->client->request('GET', self::PENDING, [], [], ['REMOTE_ADDR' => self::IP, 'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testFailedAttemptsFromOneAddressAreLimitedButTheRightTokenNeverIs(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->get(token: 'wrong');
            self::assertResponseStatusCodeSame(401);
        }
        $this->get(token: 'wrong');
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));

        // the check itself, with the right token, still gets through from the same address
        $this->get();
        self::assertResponseIsSuccessful();
        for ($i = 0; $i < 15; ++$i) {
            $this->get();
        }
        self::assertResponseIsSuccessful();
    }

    public function testPendingListsOnlyUncheckedCertificatesOldestFirst(): void
    {
        $first = $this->certificate('Пазителя на третия етаж');
        $this->certificate('Одобрен', CertificateStatus::Approved);
        $this->certificate('Отхвърлен', CertificateStatus::Rejected);
        $this->certificate('Съмнителен', CertificateStatus::Unsure);
        $second = $this->certificate('Втори');

        $this->get();
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['items' => [
            ['id' => $first->getId(), 'name' => 'Пазителя на третия етаж', 'action' => 'Действие на Пазителя на третия етаж.'],
            ['id' => $second->getId(), 'name' => 'Втори', 'action' => 'Действие на Втори.'],
        ]], $this->answer());
        // Cyrillic is sent as it is, and the secret key is never sent
        self::assertStringContainsString('Пазителя', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString($first->getSecret(), (string) $this->client->getResponse()->getContent());
    }

    public function testPendingLimit(): void
    {
        for ($i = 1; $i <= 120; ++$i) {
            $this->em->persist(new Certificate('Име '.$i, 'Действие.', new \DateTimeImmutable()));
        }
        $this->em->flush();

        foreach (['' => 50, '?limit=3' => 3, '?limit=100' => 100, '?limit=500' => 100, '?limit=0' => 1, '?limit=abc' => 50, '?limit=-5' => 50] as $query => $expected) {
            $this->get(self::PENDING.$query);
            self::assertCount($expected, $this->answer()['items'], 'limit "'.$query.'"');
        }
        self::assertSame('Име 1', $this->answer()['items'][0]['name']);
    }

    public function testVerdictsAreRecorded(): void
    {
        $approved = $this->certificate('Първи');
        $rejected = $this->certificate('Втори');
        $unsure = $this->certificate('Трети');
        $untouched = $this->certificate('Четвърти');

        $this->send(['verdicts' => [
            ['id' => $approved->getId(), 'verdict' => 'approved', 'reason' => ''],
            ['id' => $rejected->getId(), 'verdict' => 'rejected', 'reason' => 'обида към назован човек'],
            ['id' => $unsure->getId(), 'verdict' => 'unsure', 'reason' => str_repeat('я', 250)],
        ]]);

        self::assertResponseIsSuccessful();
        self::assertSame(['updated' => 3, 'skipped' => 0], $this->answer());

        $approved = $this->reload($approved);
        self::assertSame(CertificateStatus::Approved, $approved->getStatus());
        self::assertNull($approved->getVerdictReason());
        self::assertNotNull($approved->getCheckedAt());

        $rejected = $this->em->find(Certificate::class, $rejected->getId());
        self::assertSame(CertificateStatus::Rejected, $rejected->getStatus());
        self::assertSame('обида към назован човек', $rejected->getVerdictReason());

        $unsure = $this->em->find(Certificate::class, $unsure->getId());
        self::assertSame(CertificateStatus::Unsure, $unsure->getStatus());
        self::assertSame(str_repeat('я', 200), $unsure->getVerdictReason());

        $untouched = $this->em->find(Certificate::class, $untouched->getId());
        self::assertSame(CertificateStatus::Pending, $untouched->getStatus());
        self::assertNull($untouched->getCheckedAt());

        // the answers are advice only: all of them are still public, the one advised against too
        foreach ([$approved, $rejected, $unsure, $untouched] as $certificate) {
            self::assertFalse($certificate->isHidden());
            $this->client->request('GET', '/u/'.$certificate->getId());
            self::assertSelectorTextContains('.cert-name', $certificate->getName());
        }
        $this->client->request('GET', '/udostoverenia/registar');
        self::assertSelectorCount(4, '.cert-entry');

        // and only the fourth is still unchecked
        $this->get();
        self::assertSame([$untouched->getId()], array_column($this->answer()['items'], 'id'));
    }

    public function testACertificateIsAnsweredOnlyOnce(): void
    {
        $byHand = $this->certificate('Вече проверен', CertificateStatus::Rejected);
        $waiting = $this->certificate('Чакащ');

        $this->send(['verdicts' => [
            ['id' => $byHand->getId(), 'verdict' => 'approved', 'reason' => 'изглежда безобидно'],
            ['id' => 999999, 'verdict' => 'approved', 'reason' => ''],
            ['id' => $waiting->getId(), 'verdict' => 'approved'],
        ]]);

        self::assertResponseIsSuccessful();
        self::assertSame(['updated' => 1, 'skipped' => 2], $this->answer());

        $byHand = $this->reload($byHand);
        self::assertSame(CertificateStatus::Rejected, $byHand->getStatus());
        self::assertNull($byHand->getVerdictReason());
        self::assertSame('2026-12-02 12:00', $byHand->getCheckedAt()->format('Y-m-d H:i'));

        // the same answer sent twice changes nothing more
        $this->send(['verdicts' => [['id' => $waiting->getId(), 'verdict' => 'rejected', 'reason' => 'втори опит']]]);
        self::assertSame(['updated' => 0, 'skipped' => 1], $this->answer());
        self::assertSame(CertificateStatus::Approved, $this->reload($waiting)->getStatus());
    }

    public function testAHiddenCertificateStaysHiddenWhateverTheCheckAnswers(): void
    {
        $certificate = $this->certificate('Скрит на ръка');
        $certificate->setIsHidden(true);
        $this->em->flush();

        // it is still read by the check ...
        $this->get();
        self::assertSame([$certificate->getId()], array_column($this->answer()['items'], 'id'));

        // ... and "approved" does not bring it back
        $this->send(['verdicts' => [['id' => $certificate->getId(), 'verdict' => 'approved', 'reason' => '']]]);
        self::assertSame(['updated' => 1, 'skipped' => 0], $this->answer());

        $certificate = $this->reload($certificate);
        self::assertSame(CertificateStatus::Approved, $certificate->getStatus());
        self::assertTrue($certificate->isHidden());
        $this->client->request('GET', '/u/'.$certificate->getId());
        self::assertSelectorNotExists('.cert-name');
    }

    public function testAMalformedRequestChangesNothing(): void
    {
        $certificate = $this->certificate('Мила');
        $good = ['id' => $certificate->getId(), 'verdict' => 'approved', 'reason' => ''];

        $bodies = [
            'not JSON' => '{verdicts',
            'no verdicts' => ['items' => []],
            'verdicts is not a list' => ['verdicts' => ['a' => $good]],
            'unknown verdict' => ['verdicts' => [$good, ['id' => $certificate->getId(), 'verdict' => 'pending', 'reason' => '']]],
            'no id' => ['verdicts' => [$good, ['verdict' => 'approved']]],
            'id is not a number' => ['verdicts' => [$good, ['id' => 'abc', 'verdict' => 'approved']]],
            'reason is not text' => ['verdicts' => [$good, ['id' => 1, 'verdict' => 'approved', 'reason' => ['x']]]],
            'too many' => ['verdicts' => array_fill(0, 101, $good)],
        ];
        foreach ($bodies as $case => $body) {
            $this->send($body);
            self::assertResponseStatusCodeSame(400, $case);
            self::assertArrayHasKey('error', $this->answer(), $case);
        }

        self::assertSame(CertificateStatus::Pending, $this->reload($certificate)->getStatus());

        // exactly a hundred is fine, and an empty list too
        $this->send(['verdicts' => array_fill(0, 100, $good)]);
        self::assertSame(['updated' => 1, 'skipped' => 99], $this->answer());
        $this->send(['verdicts' => []]);
        self::assertSame(['updated' => 0, 'skipped' => 0], $this->answer());
    }

    public function testOnlyTheDocumentedMethodsExist(): void
    {
        $this->client->request('POST', self::PENDING, [], [], $this->headers(self::TOKEN));
        self::assertResponseStatusCodeSame(405);
        $this->get(self::VERDICTS);
        self::assertResponseStatusCodeSame(405);
    }
}
