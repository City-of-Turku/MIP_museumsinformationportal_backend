<?php

namespace Tests\Feature\Rak;

use App\Kayttaja;
use Illuminate\Support\Facades\DB;

trait KiinteistoFixtures
{
    private function kylaId(): int
    {
        return $this->firstLiveId('kyla');
    }

    private function unusedKiinteistotunnus(): string
    {
        do {
            $tunnus = '999-999-9999-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (DB::table('kiinteisto')->where('kiinteistotunnus', $tunnus)->exists());

        return $tunnus;
    }

    private function kiinteistoBody(array $overrides = []): array
    {
        return array_merge([
            'kyla' => ['id' => $this->kylaId()],
            'kiinteistotunnus' => $this->unusedKiinteistotunnus(),
            'nimi' => 'Testikiinteistö',
            'sijainti' => '22.266667 60.451667',
            'julkinen' => true,
        ], $overrides);
    }

    private function createKiinteisto(Kayttaja $user): int
    {
        return $this->postJson('/api/kiinteisto', $this->kiinteistoBody(), $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function kiinteistoRow(int $id): array
    {
        return (array) DB::table('kiinteisto')->where('id', $id)->first();
    }
}
