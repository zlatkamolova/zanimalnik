<?php

namespace App\Search;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class IndexNow
{
    private const HOST = 'zanimalnik.com';
    // Public proof of ownership, also served as /<key>.txt.
    public const KEY = 'e97baa4d5da814f4ff726861f5ff84d3';

    public function __construct(
        private IndexNowPages $pages,
        private HttpClientInterface $http,
        private ClockInterface $clock,
        private Filesystem $files,
        #[Autowire('%kernel.project_dir%/var/indexnow.json')] private string $file,
        #[Autowire('%env(bool:INDEXNOW_ENABLED)%')] private bool $enabled,
    ) {
    }

    /** Called under the existing post-deploy lock. Keep the last accepted snapshot across cache clears. */
    public function sync(): void
    {
        if (!$this->enabled) {
            return;
        }

        $state = $this->read();
        $now = $this->clock->now()->getTimestamp();
        if (($state['retry'] ?? 0) > $now) {
            return;
        }

        $previous = $state['sent'] ?? [];
        $current = $this->pages->snapshot();
        // Include former public URLs once when they disappear or change slug.
        $diff = array_diff_assoc($current, $previous) + array_diff_key($previous, $current);
        if (!$diff) {
            if (isset($state['retry'])) {
                $this->save(['sent' => $previous, 'accepted' => $state['accepted'] ?? null]);
            }

            return;
        }

        $paths = array_slice(array_keys($diff), 0, 10000);
        $origin = 'https://'.self::HOST;
        try {
            $code = $this->http->request('POST', 'https://api.indexnow.org/indexnow', [
                'json' => [
                    'host' => self::HOST, 'key' => self::KEY, 'keyLocation' => $origin.'/'.self::KEY.'.txt',
                    'urlList' => array_map(static fn ($path) => $origin.$path, $paths),
                ],
                'max_redirects' => 0, 'timeout' => 5, 'max_duration' => 10,
            ])->getStatusCode();
        } catch (TransportExceptionInterface) {
            $code = 0;
        }

        $attempt = ['time' => $now, 'count' => count($paths), 'code' => $code];
        if (!in_array($code, [200, 202], true)) {
            $failures = min(9, ($state['failures'] ?? 0) + 1);
            $this->save([
                'sent' => $previous, 'accepted' => $state['accepted'] ?? null, 'failed' => $attempt,
                'failures' => $failures, 'retry' => $now + min(86400, 300 * 2 ** $failures),
            ]);

            return;
        }
        foreach ($paths as $path) {
            if (isset($current[$path])) {
                $previous[$path] = $current[$path];
            } else {
                unset($previous[$path]);
            }
        }
        $this->save(['sent' => $previous, 'accepted' => $attempt]);
    }

    /** Aggregate status only, for the admin dashboard. */
    public function status(): ?array
    {
        if (!$this->enabled) {
            return null;
        }

        try {
            return array_intersect_key($this->read(), array_flip(['accepted', 'failed', 'retry']));
        } catch (\JsonException|\Symfony\Component\Filesystem\Exception\IOExceptionInterface) {
            return ['unavailable' => true];
        }
    }

    private function read(): array
    {
        return is_file($this->file) ? json_decode($this->files->readFile($this->file), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private function save(array $state): void
    {
        $this->files->dumpFile($this->file, json_encode($state, JSON_THROW_ON_ERROR));
    }
}
