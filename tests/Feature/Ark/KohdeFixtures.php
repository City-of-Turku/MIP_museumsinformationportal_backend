<?php

namespace Tests\Feature\Ark;

use App\Kayttaja;

trait KohdeFixtures
{
    private function pointSijainti(float $lon, float $lat): array
    {
        return [
            'geometry' => ['type' => 'Point', 'coordinates' => [$lon, $lat]],
            'properties' => ['tuhoutunut' => false],
        ];
    }

    private function createKohde(Kayttaja $user, array $properties = []): int
    {
        $body = ['properties' => array_merge([
            'nimi' => 'Testikohde',
            'sijainnit' => [$this->pointSijainti(22.266667, 60.451667)],
            'alakohteet' => [],
        ], $properties)];

        return $this->postJson('/api/kohde', $body, $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }
}
