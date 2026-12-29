<?php

namespace App\Branding;

/**
 * The typefaces an administrator may choose for the interface.
 *
 * Every one is built into the assets (vite.config.js) and served by Checkin itself: no visitor is
 * ever sent to a font host, which would hand their address to a third party (GDPR). "System" loads
 * nothing at all and uses the typeface of the device.
 */
enum Font: string
{
    case InstrumentSans = 'instrument-sans';
    case Inter = 'inter';
    case Geist = 'geist';
    case IbmPlexSans = 'ibm-plex-sans';
    case DmSans = 'dm-sans';
    case Manrope = 'manrope';
    case SourceSans3 = 'source-sans-3';
    case OpenSans = 'open-sans';
    case Poppins = 'poppins';
    case Montserrat = 'montserrat';
    case Lora = 'lora';
    case System = 'system';

    public const self DEFAULT = self::InstrumentSans;

    private const string SANS = "ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'";

    private const string SERIF = "ui-serif, Georgia, Cambria, 'Times New Roman', Times, serif";

    public function label(): string
    {
        return match ($this) {
            self::InstrumentSans => 'Instrument Sans',
            self::Inter => 'Inter',
            self::Geist => 'Geist',
            self::IbmPlexSans => 'IBM Plex Sans',
            self::DmSans => 'DM Sans',
            self::Manrope => 'Manrope',
            self::SourceSans3 => 'Source Sans 3',
            self::OpenSans => 'Open Sans',
            self::Poppins => 'Poppins',
            self::Montserrat => 'Montserrat',
            self::Lora => 'Lora',
            self::System => 'System',
        };
    }

    /**
     * The name of the family in the built assets (the `@fonts` directive), or null when nothing is loaded.
     */
    public function alias(): ?string
    {
        return $this === self::System ? null : $this->value;
    }

    /**
     * The value of `font-family`. Family names come from this list, never from what somebody typed.
     */
    public function stack(): string
    {
        return match ($this) {
            self::System => self::SANS,
            self::Lora => "'Lora', ".self::SERIF,
            default => "'".$this->label()."', ".self::SANS,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $font): string => $font->label(), self::cases()));
    }
}
