<?php

namespace App\Enums;

enum UserStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'قيد المراجعة',
            self::Active => 'مفعّل',
            self::Suspended => 'موقوف',
            self::Rejected => 'مرفوض',
        };
    }

    /**
     * Why the API refuses this account (login and every authenticated call share it).
     * null for an active account. Rejected is told the same as suspended.
     *
     * @return array{message: string, code: string}|null
     */
    public function apiRefusal(): ?array
    {
        return match ($this) {
            self::Active => null,
            self::Pending => ['message' => 'طلبك لسه قيد المراجعة، وهنبلّغك أول ما يتقبل.', 'code' => 'pending_review'],
            self::Suspended, self::Rejected => ['message' => 'الحساب ده موقوف. تواصل مع الأكاديمية.', 'code' => 'suspended'],
        };
    }
}
