<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Download;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Model\OrderState;
use Symfony\Component\Clock\ClockInterface;

final readonly class DownloadEntitlements
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Grants each variant of a paid order that has a file once: the lines' own variants, and the components a bundle
     * line was sold with. An order that is not paid, or was granted before, is left as it is.
     *
     * @return int how many downloads were granted
     */
    public function grant(Order $order): int
    {
        if ($this->countFor($order) > 0) {
            return 0;
        }

        return $this->grantMissing($order);
    }

    /**
     * Grants the variants of a paid order that have a file now and that the order has no download for yet, revoked or
     * not, such as variants given a file after the sale.
     *
     * @return int how many downloads were granted
     */
    public function grantMissing(Order $order): int
    {
        $customer = $order->getCustomer();
        if (OrderState::Paid !== $order->getState() || null === $customer) {
            return 0;
        }

        $granted = array_fill_keys($this->grantedVariantIds($order), true);
        $now = $this->clock->now();
        $count = 0;
        foreach ($order->getLines() as $line) {
            $candidates = [[$line->getVariant(), $line->getSku(), $line->getTitle(), $line->getFormat()]];
            foreach ($line->getAllocations() as $allocation) {
                $candidates[] = [$allocation->getVariant(), $allocation->getSku(), $allocation->getTitle(), $allocation->getFormat()];
            }
            foreach ($candidates as [$variant, $sku, $title, $format]) {
                if (!$variant instanceof ProductVariant || null === $variant->getFilePath() || isset($granted[(string) $variant->getId()])) {
                    continue;
                }
                $granted[(string) $variant->getId()] = true;
                $this->entityManager->persist(new DownloadEntitlement($order, $customer, $variant, $sku, $title, $format, $now));
                ++$count;
            }
        }
        if ($count > 0) {
            $this->entityManager->flush();
        }

        return $count;
    }

    /**
     * Revokes the files of a refund's lines when it removes downloads, except those the customer keeps through another
     * line of the order.
     */
    public function revokeRefunded(OrderRefund $refund): void
    {
        if (!$refund->isRemoveDownloads()) {
            return;
        }
        $removed = [];
        foreach ($refund->getOrder()->getRefunds() as $other) {
            foreach ($other->isRemoveDownloads() ? $other->getLines() : [] as $line) {
                $removed[] = $line->getLine();
            }
        }
        $revoked = $kept = [];
        foreach ($refund->getOrder()->getLines() as $line) {
            $skus = [$line->getSku(), ...$line->getComponentSkus()];
            if (\in_array($line, $removed, true)) {
                array_push($revoked, ...$skus);
            } else {
                array_push($kept, ...$skus);
            }
        }
        $skus = array_values(array_diff($revoked, $kept));
        if ([] !== $skus) {
            $this->revoke($refund->getOrder(), $skus);
        }
    }

    /**
     * @param list<string>|null $skus null for every download of the order
     */
    public function revoke(Order $order, ?array $skus = null): void
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->update(DownloadEntitlement::class, 'entitlement')
            ->set('entitlement.revokedAt', ':now')
            ->where('entitlement.order = :order')
            ->andWhere('entitlement.revokedAt IS NULL')
            ->setParameter('now', $this->clock->now(), 'datetime_immutable')
            ->setParameter('order', $order->getId(), 'uuid');
        if (null !== $skus) {
            $queryBuilder->andWhere('entitlement.sku IN (:skus)')->setParameter('skus', $skus);
        }
        $queryBuilder->getQuery()->execute();
    }

    public function countFor(Order $order, bool $includeRevoked = true): int
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('COUNT(entitlement.id)')
            ->from(DownloadEntitlement::class, 'entitlement')
            ->where('entitlement.order = :order')
            ->setParameter('order', $order->getId(), 'uuid');
        if (!$includeRevoked) {
            $queryBuilder->andWhere('entitlement.revokedAt IS NULL');
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    public function recordDownload(DownloadEntitlement $entitlement): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(DownloadEntitlement::class, 'entitlement')
            ->set('entitlement.downloadCount', 'entitlement.downloadCount + 1')
            ->set('entitlement.lastDownloadedAt', ':now')
            ->where('entitlement.id = :id')
            ->setParameter('now', $this->clock->now(), 'datetime_immutable')
            ->setParameter('id', $entitlement->getId(), 'uuid')
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<string>
     */
    private function grantedVariantIds(Order $order): array
    {
        $ids = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(entitlement.variant)')
            ->from(DownloadEntitlement::class, 'entitlement')
            ->where('entitlement.order = :order')
            ->andWhere('entitlement.variant IS NOT NULL')
            ->setParameter('order', $order->getId(), 'uuid')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(static fn (mixed $id): string => (string) $id, $ids);
    }
}
