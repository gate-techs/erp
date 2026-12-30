<?php

namespace Modules\Accounting\Support;

use Modules\HR\Models\Employee;
use Modules\Inventory\Models\Supplier;

/**
 * The party of a ledger line as one text: "student:12", or "customer:=name" for the lines of
 * the old books that hold only a name.
 */
class LedgerParty
{
    public const STUDENT = 'student';
    public const SUPPLIER = 'supplier';
    public const EMPLOYEE = 'employee';
    public const CUSTOMER = 'customer';

    /** Lines without any party. */
    public const NONE = 'none';

    /** Type => what journal_entry_lines.partner_type holds. */
    public const PARTNER_TYPES = [
        self::STUDENT => 'student',
        self::SUPPLIER => Supplier::class,
        self::EMPLOYEE => Employee::class,
        self::CUSTOMER => 'customer',
    ];

    //--------------------------------------------------
    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::STUDENT => __('Student'),
            self::SUPPLIER => __('Supplier'),
            self::EMPLOYEE => __('Employee'),
            self::CUSTOMER => __('Customer / other'),
        ];
    }

    //--------------------------------------------------
    /** The old books hold only a name: the code of a student (S08508), or the name of a supplier. */
    public static function isStudentCode(?string $name): bool
    {
        return preg_match('/^S\d+$/', (string) $name) === 1;
    }

    //--------------------------------------------------
    /**
     * @param  string[]  $employeeNames  the employees the old books hold as customers
     */
    public static function key(?string $partnerType, ?int $id, ?string $name, array $employeeNames = []): string
    {
        if ($partnerType === null) {
            return self::NONE;
        }

        $type = array_search($partnerType, self::PARTNER_TYPES, true) ?: self::CUSTOMER;

        if ($type === self::CUSTOMER && in_array($name, $employeeNames, true)) {
            $type = self::EMPLOYEE;
        }

        return $type . ':' . ($id ?? '=' . $name);
    }

    //--------------------------------------------------
    /**
     * @return array{type: string, id: ?int, name: ?string}|null
     */
    public static function parse(?string $key): ?array
    {
        if (! preg_match('/^(student|supplier|employee|customer):(?:(\d+)|=(.+))$/us', (string) $key, $match)) {
            return null;
        }

        return [
            'type' => $match[1],
            'id' => ($match[2] ?? '') !== '' ? (int) $match[2] : null,
            'name' => $match[3] ?? null,
        ];
    }

    //--------------------------------------------------
    public static function type(string $key): ?string
    {
        return self::parse($key)['type'] ?? null;
    }

    //--------------------------------------------------
    /** What a supplier is owed is a credit; the others owe us. */
    public static function isDebitNormal(?string $type): bool
    {
        return $type !== self::SUPPLIER;
    }
}
