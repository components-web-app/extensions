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
use Silverback\EcommerceBundle\Email\ReviewMailer;
use Silverback\EcommerceBundle\Entity\ProductReview;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProcessorInterface<ProductReview, ProductReview>
 */
final readonly class ReviewPostProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<ProductReview, ProductReview> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private ReviewMailer $mailer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProductReview
    {
        \assert($data instanceof ProductReview);
        $review = $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        $this->mailer->sendNewReviewToAdmins($review);

        return $review;
    }
}
