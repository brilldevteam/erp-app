<?php

namespace Tests\Smoke;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
use Workdo\Hrm\Http\Requests\StoreEmployeeRequest;
use Workdo\Hrm\Http\Requests\UpdateEmployeeRequest;

class EmployeeSalaryRangeTest extends TestCase
{
    public function test_employee_salary_rules_match_decimal_column(): void
    {
        foreach ([StoreEmployeeRequest::class, UpdateEmployeeRequest::class] as $requestClass) {
            $rules = (new $requestClass())->rules()['basic_salary'];

            $this->assertFalse(Validator::make(['basic_salary' => '99999999.99'], ['basic_salary' => $rules])->fails());
            $this->assertTrue(Validator::make(['basic_salary' => '100000000'], ['basic_salary' => $rules])->fails());
            $this->assertTrue(Validator::make(['basic_salary' => '99999999.999'], ['basic_salary' => $rules])->fails());
        }
    }
}
