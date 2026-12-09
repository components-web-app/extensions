<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Exception;

use ApiPlatform\Metadata\Exception\ProblemExceptionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A download link refused by the site's DownloadAccessCheckerInterface. Its problem type tells a front end that the
 * detail is the reason to show the customer.
 */
final class DownloadAccessDeniedException extends AccessDeniedHttpException implements ProblemExceptionInterface
{
    public const string TYPE = '/errors/download-access';

    public function __construct(string $reason)
    {
        parent::__construct($reason);
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getTitle(): string
    {
        return 'Download refused';
    }

    public function getStatus(): int
    {
        return $this->getStatusCode();
    }

    public function getDetail(): string
    {
        return $this->getMessage();
    }

    public function getInstance(): ?string
    {
        return null;
    }
}
