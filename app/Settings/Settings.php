<?php

namespace App\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The values the administrators choose, kept in the database and read once per request.
 *
 * Reading never fails: before the first migration, or while the database is away, there are
 * simply no settings and everything falls back to the configuration.
 */
class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            return $this->values = Setting::query()->get(['key', 'value'])
                ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
                ->all();
        } catch (Throwable) {
            // Not remembered: the table may be there a moment later (migrations, a database that comes back).
            return [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function string(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Writes the values given; null forgets one.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                if ($value === null || $value === '') {
                    Setting::query()->whereKey($key)->delete();
                } else {
                    Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                }
            }
        });

        $this->flush();
    }

    public function flush(): void
    {
        $this->values = null;
    }
}
