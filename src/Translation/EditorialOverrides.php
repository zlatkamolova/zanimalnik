<?php

namespace App\Translation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Translation\TranslatorBagInterface;

/** Apply edits after locale resolution, including on Live Component requests. */
final class EditorialOverrides
{
    private array $original = [];

    public function __construct(private TranslatorBagInterface $translator, private Connection $db)
    {
    }

    #[AsEventListener(priority: 10)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || 'en' !== $event->getRequest()->getLocale()) {
            return;
        }
        try {
            $rows = $this->db->fetchAllAssociative('SELECT domain, source, translation FROM english_translations');
        } catch (TableNotFoundException) {
            // The host runs migrations asynchronously after deploying the files.
            return;
        }
        $catalogue = $this->translator->getCatalogue('en');
        foreach ($rows as $row) {
            $domain = $row['domain'];
            $this->original[$domain] ??= $catalogue->all($domain);
            $catalogue->set($row['source'], $row['translation'], $domain);
        }
    }

    #[AsEventListener]
    public function onKernelFinishRequest(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            foreach ($this->original as $domain => $messages) {
                $this->translator->getCatalogue('en')->replace($messages, $domain);
            }
            $this->original = [];
        }
    }
}
