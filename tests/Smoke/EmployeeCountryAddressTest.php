<?php

namespace Tests\Smoke;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
use Workdo\Hrm\Http\Requests\StoreEmployeeRequest;

/**
 * Employee address follows the chosen country: Qatar needs only the country
 * (zone / street / building / QID optional but numeric), Saudi Arabia needs the
 * national address, every other country keeps the normal address lines.
 */
class EmployeeCountryAddressTest extends TestCase
{
    private function errors(array $input): array
    {
        $request = StoreEmployeeRequest::create('/', 'POST', $input);
        $prepare = new \ReflectionMethod($request, 'prepareForValidation');
        $prepare->invoke($request);
        $rules = (new \ReflectionMethod($request, 'employeeAddressRules'))->invoke($request);

        return Validator::make($request->all(), $rules)->errors()->keys();
    }

    public function test_qatar_needs_only_country_and_checks_numbers(): void
    {
        $this->assertSame([], $this->errors(['country' => 'Qatar', 'country_code' => 'QA']));
        $this->assertSame([], $this->errors(['country' => 'Qatar', 'zone_number' => '56', 'qid_number' => '28763400123']));
        $this->assertEqualsCanonicalizing(['zone_number', 'qid_number'], $this->errors([
            'country' => 'Qatar', 'country_code' => 'QA', 'zone_number' => '5a', 'qid_number' => '123',
        ]));
    }

    public function test_saudi_needs_national_address(): void
    {
        $this->assertEqualsCanonicalizing(
            ['building_number', 'street_name', 'district', 'city', 'postal_code', 'secondary_number'],
            $this->errors(['country' => 'Saudi Arabia', 'country_code' => 'SA'])
        );
        $this->assertSame([], $this->errors([
            'country' => 'Saudi Arabia', 'country_code' => 'SA', 'building_number' => '1234', 'street_name' => 'King Fahd Road',
            'district' => 'Al Olaya', 'city' => 'Riyadh', 'postal_code' => '12211', 'secondary_number' => '5678',
            'saudi_identity_number' => '1012345678',
        ]));
    }

    public function test_other_countries_keep_normal_address(): void
    {
        $this->assertEqualsCanonicalizing(
            ['address_line_1', 'city', 'state', 'postal_code'],
            $this->errors(['country' => 'Sri Lanka', 'country_code' => 'LK'])
        );
        $this->assertContains('country', $this->errors([]));
    }
}
