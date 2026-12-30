<?php

namespace Tests\Feature\Ark;

use Illuminate\Support\Str;
use Tests\TestCase;

class KoriTest extends TestCase
{
    private function assertOnlyBasicFields(int $userId, ?array $kayttajat): void
    {
        $this->assertCount(1, $kayttajat);
        $this->assertSame($userId, $kayttajat[0]['id']);
        $this->assertEqualsCanonicalizing(
            ['id', 'etunimi', 'sukunimi', 'sahkoposti', 'organisaatio'],
            array_keys($kayttajat[0])
        );
    }

    public function test_shared_users_of_kori_have_only_basic_fields(): void
    {
        $headers = $this->authHeaders($this->makeUser('pääkäyttäjä', 'pääkäyttäjä'));
        $shared = $this->makeUser('katselija', 'katselija');

        $created = $this->postJson('/api/kori', [
            'kori' => ['properties' => [
                'korityyppi' => ['id' => $this->firstLiveId('korityyppi')],
                'nimi' => 'Testikori ' . Str::random(10),
                'kuvaus' => 'Testikuvaus',
                'mip_alue' => 'ARK',
                'museon_kori' => false,
                'kori_id_lista' => [],
            ]],
            'jaetut_kayttajat' => [$shared->id],
        ], $headers)->assertOk();
        $id = $created->json('data.properties.id');
        $this->assertOnlyBasicFields($shared->id, $created->json('data.properties.kayttajat'));

        $read = $this->getJson("/api/kori/$id", $headers)->assertOk();
        $this->assertOnlyBasicFields($shared->id, $read->json('data.properties.kayttajat'));

        $features = $this->getJson('/api/kori?mip_alue=ARK', $headers)->assertOk()->json('data.features');
        $listed = array_column(array_column($features, 'properties'), null, 'id');
        $this->assertArrayHasKey($id, $listed);
        $this->assertOnlyBasicFields($shared->id, $listed[$id]['kayttajat']);
    }
}
