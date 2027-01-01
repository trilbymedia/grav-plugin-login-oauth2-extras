<?php
namespace Grav\Plugin\Login\OAuth2\Providers;

use Grav\Common\Grav;
use Grav\Common\Session;
use League\OAuth2\Client\Token\AccessTokenInterface;

class AnyOAuthProvider extends ExtraProvider
{
    protected $name = 'AnyOAuth';
    protected $classname = 'League\\OAuth2\\Client\\Provider\\GenericProvider';

    /** @var string Upstream provider AnyOAuth should use. */
    protected $upstreamProvider = 'google';

    public function initProvider(array $options) : void
    {
        $provider = $this->config->get('providers.anyoauth.options.provider', 'google');
        if (!in_array($provider, ['google', 'github', 'email'], true)) {
            $provider = 'google';
        }
        $this->upstreamProvider = $provider;

        $options += [
            'clientId'                => $this->config->get('providers.anyoauth.client_id'),
            'clientSecret'            => $this->config->get('providers.anyoauth.client_secret'),
            'redirectUri'             => $this->getCallbackUri(),
            'urlAuthorize'            => 'https://api.anyoauth.com/authorize',
            'urlAccessToken'          => 'https://api.anyoauth.com/v1/token',
            'urlResourceOwnerDetails' => 'https://api.anyoauth.com/v1/profile',
            'responseResourceOwnerId' => 'subject',
            'scopeSeparator'          => ' ',
            'pkceMethod'              => 'S256',
        ];

        parent::initProvider($options);
    }

    public function getAuthorizationUrl()
    {
        $scope = $this->config->get('providers.anyoauth.options.scope', ['profile']);
        if (!is_array($scope)) {
            $scope = preg_split('/[\s,]+/', (string)$scope, -1, PREG_SPLIT_NO_EMPTY);
        }

        $options = [
            'state' => $this->state,
            'scope' => $scope,
            'provider' => $this->upstreamProvider,
        ];

        $authorizationUrl = $this->provider->getAuthorizationUrl($options);

        // The PKCE code is generated with the authorization URL and needed
        // again for the token request in the callback, which uses a fresh
        // provider instance: keep it in the session.
        /** @var Session $session */
        $session = Grav::instance()['session'];
        $session->oauth2_anyoauth_pkce_code = $this->provider->getPkceCode();

        return $authorizationUrl;
    }

    public function getAccessToken($grant, array $options = []): AccessTokenInterface
    {
        /** @var Session $session */
        $session = Grav::instance()['session'];
        $pkce_code = $session->oauth2_anyoauth_pkce_code ?? null;
        unset($session->oauth2_anyoauth_pkce_code);

        if ($pkce_code) {
            $this->provider->setPkceCode($pkce_code);
        }

        return parent::getAccessToken($grant, $options);
    }

    public function getUserData($user)
    {
        $data = $user->toArray();

        $subject = $data['subject'] ?? null;
        if (!is_string($subject) || trim($subject) === '') {
            throw new \RuntimeException('AnyOAuth userinfo is missing a subject');
        }

        $email = isset($data['email']) && is_string($data['email']) && $data['email'] !== ''
            ? $data['email']
            : null;
        $username = isset($data['username']) && is_string($data['username']) && $data['username'] !== ''
            ? $data['username']
            : null;
        $name = isset($data['name']) && is_string($data['name']) && $data['name'] !== ''
            ? $data['name']
            : null;
        $avatar = isset($data['avatarUrl']) && is_string($data['avatarUrl']) && $data['avatarUrl'] !== ''
            ? $data['avatarUrl']
            : null;
        $login = $username ?: ($email !== null ? strstr($email, '@', true) : $subject);
        $provider = isset($data['provider']) && is_string($data['provider']) && $data['provider'] !== ''
            ? $data['provider']
            : $this->upstreamProvider;

        $data_user = [
            'id'         => $subject,
            'login'      => $login,
            'fullname'   => $name ?: ($username ?: $login),
            'email'      => $email,
            'anyoauth'   => [
                'email_verified' => (bool)($data['emailVerified'] ?? false),
                'avatar_url'     => $avatar,
                'provider'       => $provider,
            ]
        ];

        return $data_user;
    }
}
