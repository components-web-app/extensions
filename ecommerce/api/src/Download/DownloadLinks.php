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

use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Model\CustomerInterface;
use Silverback\EcommerceBundle\Model\DownloadLink;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Signs short-lived links to one entitlement's file for its customer, whose id is one of the signed parameters. The key
 * is derived from the kernel secret for this use only.
 */
final readonly class DownloadLinks
{
    public const string ROUTE = 'silverback_ecommerce_download';
    public const string CUSTOMER_PARAMETER = 'customer';
    public const string EXPIRED = 'This download link has expired. Please ask for a new one.';
    public const string NOT_VALID = 'This download link is not valid.';

    private UriSigner $signer;

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        string $secret,
        #[Autowire(param: 'silverback_ecommerce.downloads.link_lifetime')]
        private int $lifetime,
    ) {
        $this->signer = new UriSigner(hash_hmac('sha256', 'silverback_ecommerce.download_link', $secret), '_signature', '_expires', $clock);
    }

    public function create(DownloadEntitlement $entitlement): DownloadLink
    {
        $expiresAt = \DateTimeImmutable::createFromInterface($this->clock->now())->modify(\sprintf('+%d seconds', $this->lifetime));
        $url = $this->urlGenerator->generate(self::ROUTE, [
            'id' => (string) $entitlement->getId(),
            self::CUSTOMER_PARAMETER => (string) $entitlement->getCustomer()->getId(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        return new DownloadLink($this->signer->sign($url, $expiresAt), $expiresAt);
    }

    /**
     * Only call it once problemWith() has accepted the request's link.
     */
    public function isForCustomer(Request $request, CustomerInterface $customer): bool
    {
        $id = $customer->getId();

        return null !== $id && $request->query->getString(self::CUSTOMER_PARAMETER) === $id->toString();
    }

    /**
     * @return string|null why the request's link is refused, or null when it is valid
     */
    public function problemWith(Request $request): ?string
    {
        try {
            $this->signer->verify($request);
        } catch (ExpiredSignedUriException) {
            return self::EXPIRED;
        } catch (SignedUriException) {
            return self::NOT_VALID;
        }

        return null;
    }
}
