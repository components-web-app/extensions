<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Serializer;

use ApiPlatform\State\SerializerContextBuilderInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Admins also read an order's revenue allocations, in the order:admin group.
 */
#[AsDecorator('api_platform.serializer.context_builder')]
final readonly class AdminOrderContextBuilder implements SerializerContextBuilderInterface
{
    public const string GROUP = 'order:admin';

    public function __construct(
        #[AutowireDecorated]
        private SerializerContextBuilderInterface $decorated,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function createFromRequest(Request $request, bool $normalization, ?array $extractedAttributes = null): array
    {
        $context = $this->decorated->createFromRequest($request, $normalization, $extractedAttributes);
        $groups = (array) ($context['groups'] ?? []);
        if ($normalization && Order::class === ($context['resource_class'] ?? null) && \in_array('order:read', $groups, true) && $this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            $context['groups'] = [...$groups, self::GROUP];
        }

        return $context;
    }
}
