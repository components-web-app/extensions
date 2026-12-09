<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Download\DownloadAccessCheckerInterface;
use Silverback\EcommerceBundle\Download\DownloadLinks;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Exception\DownloadAccessDeniedException;
use Silverback\EcommerceBundle\Model\DownloadLink;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<DownloadEntitlement, DownloadLink>
 */
final readonly class DownloadLinkProcessor implements ProcessorInterface
{
    public function __construct(
        private CurrentCustomer $customers,
        private DownloadAccessCheckerInterface $access,
        private DownloadLinks $links,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DownloadLink
    {
        $entitlement = $context['read_data'] ?? $data;
        $customer = $this->customers->find();
        if (!$entitlement instanceof DownloadEntitlement || null === $customer || !$entitlement->belongsTo($customer->getUser()) || $entitlement->isRevoked()) {
            throw new NotFoundHttpException('Not Found');
        }
        $refusal = $this->access->check($entitlement, $customer);
        if (null !== $refusal) {
            throw new DownloadAccessDeniedException($refusal);
        }

        return $this->links->create($entitlement);
    }
}
