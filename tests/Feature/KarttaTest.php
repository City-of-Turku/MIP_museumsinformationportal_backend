<?php

namespace Tests\Feature;

use Tests\TestCase;

class KarttaTest extends TestCase
{
    private const URL = '/api/kartta/getfeatureinfo?featureinfourl=http%3A%2F%2F127.0.0.1%3A1%2F';

    public function test_featureinfo_without_token_is_refused(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_featureinfo_with_unknown_url_is_refused(): void
    {
        $headers = $this->authHeaders($this->makeUser('katselija', 'katselija'));

        $this->getJson(self::URL, $headers)->assertStatus(400);
    }
}
