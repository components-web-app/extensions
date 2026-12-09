<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Customer\CurrentCustomer;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Download\DownloadFilename;
use Silverback\EcommerceBundle\Download\DownloadLinks;
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a purchased file from private storage to the customer a valid signed link was made for, who must be signed
 * in: the link alone is not enough.
 */
final readonly class DownloadController
{
    public const string SIGN_IN = 'Sign in to download this file.';
    public const string ANOTHER_ACCOUNT = 'This download belongs to another account.';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DownloadLinks $links,
        private DownloadEntitlements $entitlements,
        private Security $security,
        private CurrentCustomer $customers,
        private LoggerInterface $logger,
        private ?FilesystemOperator $storage,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $problem = $this->links->problemWith($request);
        if (null !== $problem) {
            return self::text($problem, Response::HTTP_FORBIDDEN);
        }

        $user = $this->security->getUser();
        if (null === $user) {
            return self::text(self::SIGN_IN, Response::HTTP_UNAUTHORIZED);
        }
        $customer = $this->customers->find();
        if (null === $customer || !$this->links->isForCustomer($request, $customer)) {
            return self::text(self::ANOTHER_ACCOUNT, Response::HTTP_FORBIDDEN);
        }

        $entitlement = Uuid::isValid($id) ? $this->entityManager->find(DownloadEntitlement::class, Uuid::fromString($id)) : null;
        if (!$entitlement instanceof DownloadEntitlement || $entitlement->isRevoked()) {
            return self::text('This download was not found.', Response::HTTP_NOT_FOUND);
        }
        if (!$entitlement->belongsTo($user)) {
            return self::text(self::ANOTHER_ACCOUNT, Response::HTTP_FORBIDDEN);
        }

        $path = $entitlement->getVariant()?->getFilePath();
        if (null === $this->storage) {
            $this->logger->critical('A file was downloaded but silverback_ecommerce.downloads.storage is not configured.', ['download' => (string) $entitlement->getId()]);

            return self::text('This file is not available at the moment.', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        try {
            if (null === $path || !$this->storage->fileExists($path)) {
                $this->logger->error('A purchased file is missing from storage.', ['download' => (string) $entitlement->getId(), 'sku' => $entitlement->getSku()]);

                return self::text('This file is no longer available.', Response::HTTP_NOT_FOUND);
            }
            $size = $this->storage->fileSize($path);
            $stream = $this->storage->readStream($path);
        } catch (FilesystemException $exception) {
            $this->logger->critical('A purchased file could not be read from storage.', ['download' => (string) $entitlement->getId(), 'exception' => $exception]);

            return self::text('This file is not available at the moment.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
        [$filename, $fallback] = DownloadFilename::from($entitlement->getTitle(), $path);
        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', self::mimeType($this->storage, $path));
        $response->headers->set('Content-Length', (string) $size);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename, $fallback));
        $response = self::private($response);

        if ($request->isMethod(Request::METHOD_GET)) {
            $this->entitlements->recordDownload($entitlement);
        }

        return $response;
    }

    private static function mimeType(FilesystemOperator $storage, string $path): string
    {
        try {
            $mimeType = $storage->mimeType($path);
        } catch (FilesystemException) {
            return 'application/octet-stream';
        }

        return 1 === preg_match('#\A[\w.+-]+/[\w.+-]+\z#', $mimeType) ? $mimeType : 'application/octet-stream';
    }

    private static function text(string $message, int $status): Response
    {
        return self::private(new Response($message, $status, ['Content-Type' => 'text/plain; charset=UTF-8']));
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
