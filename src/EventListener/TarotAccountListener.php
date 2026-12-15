<?php

namespace App\EventListener;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;

/** Also remove personal data on hosts where users cannot participate in an InnoDB cascade. */
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postRemove)]
final class TarotAccountListener
{
    /** Doctrine clears generated ids before postRemove. */
    private \WeakMap $ids;

    public function __construct()
    {
        $this->ids = new \WeakMap();
    }

    public function preRemove(PreRemoveEventArgs $event): void
    {
        $user = $event->getObject();
        if ($user instanceof User) {
            $this->ids[$user] = $user->getId();
        }
    }

    public function postRemove(PostRemoveEventArgs $event): void
    {
        $user = $event->getObject();
        if (!isset($this->ids[$user])) {
            return;
        }

        $db = $event->getObjectManager()->getConnection();
        $db->delete('tarot_reading', ['user_id' => $this->ids[$user]]);
        $db->delete('tarot_draw', ['user_id' => $this->ids[$user]]);
        unset($this->ids[$user]);
    }
}
