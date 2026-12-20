<?php
namespace App\OAuth;

use League\OAuth2\Client\Provider\ResourceOwnerInterface;

class BasecampResourceOwner implements ResourceOwnerInterface
{
    protected $response;

    public function __construct(array $response)
    {
        $this->response = $response;
    }

    public function getId()
    {
        return $this->response['identity']['id'] ?? null;
    }

    public function toArray()
    {
        return $this->response;
    }

    public function getEmail()
    {
        return $this->response['identity']['email_address'] ?? null;
    }

    public function getName()
    {
        $firstName = $this->response['identity']['first_name'] ?? '';
        $lastName = $this->response['identity']['last_name'] ?? '';
        return trim($firstName . ' ' . $lastName);
    }

    public function getAccounts()
    {
        return $this->response['accounts'] ?? [];
    }
}
