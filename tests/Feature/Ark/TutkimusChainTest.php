<?php

namespace Tests\Feature\Ark;

use Tests\TestCase;

class TutkimusChainTest extends TestCase
{
    use TutkimusFixtures;

    public function test_tutkimus_returns_tutkimusalue_as_polygon_then_point_feature(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $chain = $this->createChain($user);
        $tutkimusId = $chain['tutkimus']['id'];

        $read = $this->getJson("/api/tutkimus/$tutkimusId", $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data.properties.tutkimusalueet')
            ->assertJsonPath('data.properties.tutkimusalueet.0.type', 'Feature')
            ->assertJsonPath('data.properties.tutkimusalueet.0.properties.id', $chain['tutkimusalue_id'])
            ->assertJsonPath('data.properties.tutkimusalueet.0.geometry.type', 'Polygon');

        $ring = $read->json('data.properties.tutkimusalueet.0.geometry.coordinates.0');
        $expected = $this->tutkimusaluePolygon();
        $this->assertCount(count($expected), $ring);
        foreach ($expected as $i => $point) {
            $this->assertEqualsWithDelta($point[0], $ring[$i][0], 0.00001);
            $this->assertEqualsWithDelta($point[1], $ring[$i][1], 0.00001);
        }

        $this->putJson("/api/tutkimusalue/{$chain['tutkimusalue_id']}", ['properties' => [
            'ark_tutkimus_id' => $tutkimusId,
            'nimi' => 'Testialue',
            'sijainti' => $this->polygonText($expected),
            'sijainti_piste' => '22.265 60.4525',
        ]], $headers)->assertOk();

        $read = $this->getJson("/api/tutkimus/$tutkimusId", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.tutkimusalueet.0.type', 'Feature')
            ->assertJsonPath('data.properties.tutkimusalueet.0.geometry.type', 'Point');

        $point = $read->json('data.properties.tutkimusalueet.0.geometry.coordinates');
        $this->assertEqualsWithDelta(22.265, $point[0], 0.00001);
        $this->assertEqualsWithDelta(60.4525, $point[1], 0.00001);
    }

    public function test_tutkimus_list_includes_new_tutkimus_with_tutkimusalue_feature(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($user);

        $features = $this->getJson('/api/tutkimus?' . http_build_query([
            'tutkimuksen_nimi' => $chain['tutkimus']['nimi'],
            'showTutkimusalueFeatures' => 'true',
        ]), $this->authHeaders($user))
            ->assertOk()
            ->json('data.features');

        $found = collect($features)->firstWhere('properties.id', $chain['tutkimus']['id']);
        $this->assertNotNull($found, 'New tutkimus missing from the list.');
        $this->assertSame($chain['tutkimusalue_id'], $found['properties']['tutkimusalueet'][0]['properties']['id']);
        $this->assertSame('Polygon', $found['properties']['tutkimusalueet'][0]['geometry']['type']);
    }

    public function test_yksikko_and_loyto_return_saved_values_and_links(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $chain = $this->createChain($user);
        $tutkimusId = $chain['tutkimus']['id'];

        $this->getJson("/api/tutkimusalue/yksikko/{$chain['yksikko_id']}", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.yksikkotunnus', 'TESTI1')
            ->assertJsonPath('data.properties.yksikon_numero', 1)
            ->assertJsonPath('data.properties.kuvaus', 'Testiyksikkö')
            ->assertJsonPath('data.properties.ark_tutkimusalue_id', $chain['tutkimusalue_id'])
            ->assertJsonPath('data.properties.tutkimusalue.tutkimus.id', $tutkimusId)
            ->assertJsonCount(1, 'data.properties.loydot')
            ->assertJsonPath('data.properties.loydot.0.id', $chain['loyto_id']);

        $this->getJson("/api/loyto/{$chain['loyto_id']}", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.luettelointinumero', 'TESTI:1:1')
            ->assertJsonPath('data.properties.alanumero', 1)
            ->assertJsonPath('data.properties.kuvaus', 'Testilöytö')
            ->assertJsonPath('data.properties.ark_tutkimusalue_yksikko_id', $chain['yksikko_id'])
            ->assertJsonPath('data.properties.yksikko.id', $chain['yksikko_id'])
            ->assertJsonPath('data.properties.yksikko.tutkimusalue.tutkimus.id', $tutkimusId)
            ->assertJsonPath('data.properties.materiaalikoodi.id', $this->firstLiveId('ark_loyto_materiaalikoodi'));
    }
}
