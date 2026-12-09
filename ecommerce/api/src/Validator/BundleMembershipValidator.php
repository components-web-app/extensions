<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Validator;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class BundleMembershipValidator extends ConstraintValidator
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof BundleMembership) {
            throw new UnexpectedTypeException($constraint, BundleMembership::class);
        }
        if (!$value instanceof ProductVariant || null === $value->getId()) {
            return;
        }

        $bundles = array_filter($this->bundlesIncluding($value), static fn (ProductVariant $bundle): bool => $bundle !== $value);
        if ([] === $bundles) {
            return;
        }
        if (!$value->getComponents()->isEmpty()) {
            $this->context->buildViolation(BundleMembership::NESTED)->atPath('components')->addViolation();
        }
        foreach ($bundles as $bundle) {
            $priced = false;
            foreach ($bundle->getComponents() as $component) {
                $priced = $priced || $component->getPrice() > 0;
            }
            if (!$priced) {
                $message = \sprintf(BundleMembership::NO_PRICED_COMPONENT, $bundle->getSku());
                $this->context->buildViolation($message)->atPath('price')->addViolation();
            }
        }
    }

    /**
     * @return list<ProductVariant>
     */
    private function bundlesIncluding(ProductVariant $variant): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('bundle')
            ->from(ProductVariant::class, 'bundle')
            ->innerJoin('bundle.components', 'component')
            ->where('component.id = :variant')
            ->setParameter('variant', $variant->getId(), 'uuid')
            ->orderBy('bundle.sku', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
