<?php
namespace App\OAuth;

use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;

class BasecampProvider extends AbstractProvider
{
    use BearerAuthorizationTrait;

    public function getBaseAuthorizationUrl()
    {
        return 'https://launchpad.37signals.com/authorization/new';
    }

    public function getBaseAccessTokenUrl(array $params)
    {
        return 'https://launchpad.37signals.com/authorization/token';
    }

    public function getResourceOwnerDetailsUrl(AccessToken $token)
    {
        return 'https://launchpad.37signals.com/authorization.json';
    }

    protected function getDefaultScopes()
    {
        return [];
    }

    protected function checkResponse(ResponseInterface $response, $data)
    {
        if ($response->getStatusCode() >= 400) {
            throw new IdentityProviderException(
                $data['error'] ?? $response->getReasonPhrase(),
                $response->getStatusCode(),
                $response
            );
        }
    }

    protected function createResourceOwner(array $response, AccessToken $token)
    {
        return new BasecampResourceOwner($response);
    }

    protected function getAuthorizationParameters(array $options)
    {
        $params = parent::getAuthorizationParameters($options);
        $params['type'] = 'web_server';
        return $params;
    }

    /**
     * Override to add 'type' parameter to token request
     * Basecamp API requires 'type' parameter in token exchange
     */
    protected function getAccessTokenRequest(array $params)
    {
        $request = parent::getAccessTokenRequest($params);
        
        // Add 'type' parameter required by Basecamp API
        $body = $request->getBody()->getContents();
        parse_str($body, $bodyParams);
        $bodyParams['type'] = 'web_server';
        
        // Rebuild the request body with type parameter
        $stream = \GuzzleHttp\Psr7\Utils::streamFor(http_build_query($bodyParams));
        $request = $request->withBody($stream);
        
        
        return $request;
    }
}
