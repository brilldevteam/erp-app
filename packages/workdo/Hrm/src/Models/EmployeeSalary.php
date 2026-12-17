<?php

namespace Workdo\Hrm\Models;

/**
 * The salary columns of an employee. It exists so that the audit trail can record them apart from the rest of the
 * employee, because only people with the payroll permission may see them.
 */
class EmployeeSalary extends Employee
{
    protected $table = 'employees';
}
