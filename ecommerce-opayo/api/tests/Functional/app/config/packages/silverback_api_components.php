<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\RefreshToken;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;

return static function (ContainerConfigurator $container): void {
    $container->services()->set('test.mercure.http_client', MockHttpClient::class);
    $container->parameters()->set('env(MAILER_EMAIL)', 'Test Books <shop@example.com>');
    $container->extension('silverback_api_components', [
        'website_name' => 'Test Books',
        'refresh_token' => [
            'handler_id' => 'silverback.api_components.refresh_token.storage.doctrine',
            'options' => ['class' => RefreshToken::class],
            'cookie_name' => 'api_components',
            'ttl' => 604800,
            'database_user_provider' => 'users',
        ],
        'user' => ['class_name' => User::class],
    ]);
    $container->extension('lexik_jwt_authentication', [
        'secret_key' => 'silverbackTestJwtSecretThatIsLongEnoughForHs256',
        'encoder' => ['signature_algorithm' => 'HS256'],
        'set_cookies' => ['api_components' => ['lifetime' => 604800]],
    ]);
    $container->extension('liip_imagine', [
        'loaders' => ['default' => ['filesystem' => ['data_root' => '%kernel.project_dir%']]],
        'resolvers' => ['default' => ['web_path' => ['web_root' => '%kernel.project_dir%/var']]],
    ]);
    $container->extension('mercure', [
        'hubs' => [
            'default' => [
                'url' => 'https://example.com/.well-known/mercure',
                'http_client' => 'test.mercure.http_client',
                'jwt' => ['secret' => 'silverbackTestMercureSecretThatIsLongEnough', 'publish' => '*', 'claims' => ['iss' => 'https://example.com', 'sub' => 'api', 'client_id' => 'api']],
            ],
        ],
    ]);
};
