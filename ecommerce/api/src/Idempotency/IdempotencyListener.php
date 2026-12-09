<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Idempotency;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Silverback\EcommerceBundle\Basket\BasketToken;
use Silverback\EcommerceBundle\Entity\IdempotencyRecord;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Routes with the ROUTE_DEFAULT default need an Idempotency-Key header. The first response to a key is stored for
 * LIFETIME and replayed for a retry with the same key and body; a different body, or a retry while the first request
 * is still running, is a conflict. A server error is not stored, so the client can retry it.
 */
final readonly class IdempotencyListener
{
    public const string ROUTE_DEFAULT = '_ecommerce_idempotent';
    public const string HEADER = 'Idempotency-Key';
    public const string LIFETIME = '24 hours';
    private const string ATTRIBUTE = '_ecommerce_idempotency_record';
    private const int MAX_KEY_LENGTH = 255;
    private const array REPLAYED_HEADERS = ['content-type', 'location', 'content-location'];

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
        private Security $security,
        private BasketToken $basketToken,
        private ClockInterface $clock,
    ) {
    }

    #[AsEventListener(KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get(self::ROUTE_DEFAULT)) {
            return;
        }

        $key = $request->headers->get(self::HEADER);
        if (null === $key || '' === trim($key) || \strlen($key) > self::MAX_KEY_LENGTH) {
            $event->setResponse(self::problem(Response::HTTP_BAD_REQUEST, \sprintf('Send an %s header of up to %d characters, new for each attempt.', self::HEADER, self::MAX_KEY_LENGTH)));

            return;
        }

        $id = hash('sha256', $this->scope($request) . "\0" . $key);
        $fingerprint = hash('sha256', $request->getMethod() . "\0" . $request->getPathInfo() . "\0" . $request->getContent());
        $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE id = ? AND created_at < ?', IdempotencyRecord::TABLE), [$id, $this->expiredBefore()], [Types::STRING, Types::DATETIME_IMMUTABLE]);

        $record = $this->connection->fetchAssociative(\sprintf('SELECT fingerprint, status_code, headers, body FROM %s WHERE id = ?', IdempotencyRecord::TABLE), [$id]);
        if (false === $record) {
            try {
                $this->connection->insert(IdempotencyRecord::TABLE, ['id' => $id, 'fingerprint' => $fingerprint, 'created_at' => $this->clock->now()], [Types::STRING, Types::STRING, Types::DATETIME_IMMUTABLE]);
            } catch (UniqueConstraintViolationException) {
                $event->setResponse(self::problem(Response::HTTP_CONFLICT, \sprintf('The first request with this %s is still being processed.', self::HEADER)));

                return;
            }
            $request->attributes->set(self::ATTRIBUTE, $id);

            return;
        }

        if (!hash_equals((string) $record['fingerprint'], $fingerprint)) {
            $event->setResponse(self::problem(Response::HTTP_CONFLICT, \sprintf('This %s was already used for a different request.', self::HEADER)));

            return;
        }
        if (null === $record['status_code']) {
            $event->setResponse(self::problem(Response::HTTP_CONFLICT, \sprintf('The first request with this %s is still being processed.', self::HEADER)));

            return;
        }

        $headers = json_decode((string) $record['headers'], true) ?: [];
        $response = new Response((string) $record['body'], (int) $record['status_code'], \is_array($headers) ? $headers : []);
        $response->headers->set('Idempotent-Replayed', 'true');
        $event->setResponse($response);
    }

    #[AsEventListener(KernelEvents::RESPONSE, priority: -1024)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $id = $request->attributes->get(self::ATTRIBUTE);
        if (!$event->isMainRequest() || !\is_string($id)) {
            return;
        }
        $request->attributes->remove(self::ATTRIBUTE);

        $response = $event->getResponse();
        if ($response->getStatusCode() >= 500) {
            $this->connection->delete(IdempotencyRecord::TABLE, ['id' => $id]);

            return;
        }

        $headers = [];
        foreach (self::REPLAYED_HEADERS as $name) {
            $value = $response->headers->get($name);
            if (null !== $value) {
                $headers[$name] = $value;
            }
        }
        $this->connection->update(IdempotencyRecord::TABLE, [
            'status_code' => $response->getStatusCode(),
            'headers' => json_encode($headers, \JSON_THROW_ON_ERROR),
            'body' => (string) $response->getContent(),
        ], ['id' => $id]);
    }

    public function prune(): int
    {
        return (int) $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE created_at < ?', IdempotencyRecord::TABLE), [$this->expiredBefore()], [Types::DATETIME_IMMUTABLE]);
    }

    private function expiredBefore(): \DateTimeImmutable
    {
        return $this->clock->now()->modify('-' . self::LIFETIME);
    }

    private function scope(Request $request): string
    {
        $user = $this->security->getUser();
        $requester = null !== $user ? 'user:' . $user->getUserIdentifier() : 'guest:' . ($this->basketToken->hashFromRequest($request) ?? '');

        return $request->attributes->getString('_route') . "\0" . $request->getPathInfo() . "\0" . $requester;
    }

    private static function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse(['title' => Response::$statusTexts[$status], 'detail' => $detail, 'status' => $status], $status, ['Content-Type' => 'application/problem+json']);
    }
}
