<?php

namespace App\Ui;

use Symfony\Component\Yaml\Yaml;

/**
 * The language packs, with the legacy keys intact.
 *
 * Decision D7: the 979 keys of `application/language/{english,french,arabic}/message_lang.php`
 * are converted ONCE (`bin/console app:i18n:import`) into
 * `translations/messages.{en,fr,ar}.yaml` and never renamed. A screen asks for
 * the same key the CI3 screen asked for, so French and Arabic stay in step
 * instead of drifting.
 *
 * Why this is not symfony/translation yet: that package is not in the vendored
 * set, and the pack format is a flat key→string map with no pluralisation,
 * domains or ICU. A 40-line loader is honest here; swapping it for the component
 * later changes one class. (Decision recorded in docs/symfony/00-PLAN.md §9.)
 */
final class Translator
{
    public const SUPPORTED = ['english', 'french', 'arabic'];

    private const FILES = [
        'english' => 'en',
        'french' => 'fr',
        'arabic' => 'ar',
    ];

    /** @var array<string,array<string,string>> locale => dictionary */
    private array $loaded = [];

    public function __construct(private readonly string $translationDir)
    {
    }

    public static function normalise(string $locale): string
    {
        return \in_array($locale, self::SUPPORTED, true) ? $locale : 'english';
    }

    /** @return array<string,string> */
    public function dictionary(string $locale): array
    {
        $locale = self::normalise($locale);

        if (!isset($this->loaded[$locale])) {
            $file = $this->translationDir . '/messages.' . self::FILES[$locale] . '.yaml';
            $this->loaded[$locale] = is_file($file)
                ? (array) Yaml::parseFile($file)
                : [];
        }

        return $this->loaded[$locale];
    }

    public function t(string $key, string $locale = 'english', ?string $fallback = null): string
    {
        $dict = $this->dictionary($locale);

        if (isset($dict[$key]) && $dict[$key] !== '') {
            return (string) $dict[$key];
        }

        $en = $this->dictionary('english');

        return (string) ($en[$key] ?? $fallback ?? $key);
    }

    /**
     * The slice of the dictionary a screen needs — never the whole pack, so the
     * payload stays small on a phone at the counter.
     *
     * @param  array<int,string> $keys
     * @return array<string,string>
     */
    public function slice(array $keys, string $locale): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->t($key, $locale);
        }

        return $out;
    }
}
