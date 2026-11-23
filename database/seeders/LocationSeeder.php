<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LocationSeeder extends Seeder
{
    private const BASE_URL = 'https://lgd-json-api.vercel.app/api';

    public function run(): void
    {
        $country = Country::updateOrCreate(
            ['code' => 'IN'],
            ['name' => 'India'],
        );

        foreach ($this->fetchAll('states') as $item) {
            State::updateOrCreate(
                ['lgd_code' => (string) $item['code']],
                [
                    'country_id' => $country->id,
                    'name' => $item['name'],
                    'local_name' => $item['localName'] ?? null,
                    'type' => $item['type'] ?? null,
                ],
            );
        }

        $stateIdsByCode = State::pluck('id', 'lgd_code');
        foreach ($this->fetchAll('cities') as $item) {
            $stateId = $stateIdsByCode->get((string) $item['stateCode']);
            if (! $stateId) {
                throw new RuntimeException("No state found for city {$item['name']} (state code {$item['stateCode']}).");
            }

            City::updateOrCreate(
                ['lgd_code' => (string) $item['code']],
                [
                    'state_id' => $stateId,
                    'name' => $item['name'],
                    'type_code' => isset($item['typeCode']) ? (string) $item['typeCode'] : null,
                    'type' => $item['type'] ?? null,
                    'district_code' => isset($item['districtCode']) ? (string) $item['districtCode'] : null,
                    'district_name' => $item['districtName'] ?? null,
                ],
            );
        }
    }

    private function fetchAll(string $resource): array
    {
        $page = 1;
        $all = [];

        do {
            $response = Http::retry(3, 500)->timeout(30)
                ->get(self::BASE_URL."/{$resource}", ['page' => $page, 'limit' => 100]);

            if ($response->failed()) {
                throw new RuntimeException("LGD API request for {$resource} page {$page} failed with HTTP {$response->status()}.");
            }

            $payload = $response->json();
            $all = array_merge($all, $payload['data'] ?? []);
            $lastPage = (int) ($payload['pagination']['pages'] ?? 1);
            $page++;
        } while ($page <= $lastPage);

        return $all;
    }
}
