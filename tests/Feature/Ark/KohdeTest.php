<?php

namespace Tests\Feature\Ark;

use Tests\TestCase;

class KohdeTest extends TestCase
{
    use KohdeFixtures;

    public function test_kohde_and_alakohde_sijainnit_come_back_as_point_features(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');

        $id = $this->createKohde($user, [
            'alakohteet' => [[
                'nimi' => 'Testialakohde',
                'sijainnit' => [$this->pointSijainti(22.267667, 60.452667)],
                'ajoitukset' => [],
            ]],
        ]);

        $read = $this->getJson("/api/kohde/$id", $this->authHeaders($user))
            ->assertOk()
            ->assertJsonCount(1, 'data.properties.sijainnit')
            ->assertJsonPath('data.properties.sijainnit.0.type', 'Feature')
            ->assertJsonPath('data.properties.sijainnit.0.geometry.type', 'Point')
            ->assertJsonPath('data.properties.sijainnit.0.properties.nimi', 'Testikohde')
            ->assertJsonPath('data.properties.sijainnit.0.properties.id', $id)
            ->assertJsonCount(1, 'data.properties.alakohteet')
            ->assertJsonCount(1, 'data.properties.alakohteet.0.sijainnit')
            ->assertJsonPath('data.properties.alakohteet.0.sijainnit.0.type', 'Feature')
            ->assertJsonPath('data.properties.alakohteet.0.sijainnit.0.geometry.type', 'Point')
            ->assertJsonPath('data.properties.alakohteet.0.sijainnit.0.properties.nimi', 'Testialakohde');

        $kohdePiste = $read->json('data.properties.sijainnit.0.geometry.coordinates');
        $this->assertEqualsWithDelta(22.266667, $kohdePiste[0], 0.00001);
        $this->assertEqualsWithDelta(60.451667, $kohdePiste[1], 0.00001);

        $alakohdePiste = $read->json('data.properties.alakohteet.0.sijainnit.0.geometry.coordinates');
        $this->assertEqualsWithDelta(22.267667, $alakohdePiste[0], 0.00001);
        $this->assertEqualsWithDelta(60.452667, $alakohdePiste[1], 0.00001);
    }
}
