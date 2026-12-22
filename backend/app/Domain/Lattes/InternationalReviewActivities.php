<?php

namespace App\Domain\Lattes;

use App\Enums\PublisherType;
use Illuminate\Support\Str;
use SimpleXMLElement;

class InternationalReviewActivities
{
    private const REVIEW_ROLE = '/\b(?:revisor(?:a|es)?|reviewers?|referee|parecerista|(?:program|programme) committee|comite de programa|peer review|revisao de artigos)\b/';

    private const EVENT_TYPE = '/\b(?:congresso|congress|conferencia|conference|simposio|symposium|workshop|seminario|seminar)\b/';

    private const INTERNATIONAL_SCOPE = '/\b(?:internaciona(?:l|is|les)|international(?:e|es)?|mundia(?:l|is|les)|world (?:conference|congress|symposium|workshop))\b/';

    /** @return list<array{type: string, venue: string, role: string, year: int, country: string, period: ?string}> */
    public static function extract(SimpleXMLElement $xml): array
    {
        $venues = self::venues();
        $reviews = [];

        foreach ($xml->{'PRODUCAO-TECNICA'}->{'TRABALHO-TECNICO'} ?? [] as $entry) {
            $basic = $entry->{'DADOS-BASICOS-DO-TRABALHO-TECNICO'};
            $detail = $entry->{'DETALHAMENTO-DO-TRABALHO-TECNICO'};
            $title = Str::squish((string) $basic['TITULO-DO-TRABALHO-TECNICO']);
            $englishTitle = Str::squish((string) $basic['TITULO-DO-TRABALHO-TECNICO-INGLES']);
            $title = $title !== '' ? $title : $englishTitle;
            $role = self::normalize(implode(' ', [$title, (string) $detail['FINALIDADE'], (string) $detail['FINALIDADE-INGLES']]));
            $year = self::year((string) $basic['ANO']);
            if ($title === '' || $year === null || ! preg_match(self::REVIEW_ROLE, $role)) {
                continue;
            }

            // Muitos trabalhos técnicos começam pelo papel exercido, seguido do nome do veículo.
            $parts = preg_split('/[.:]\s+|\s+[–—-]\s+/u', $title, 2);
            $hasRolePrefix = count($parts) === 2 && preg_match(self::REVIEW_ROLE, self::normalize($parts[0]));
            $venue = $hasRolePrefix ? $parts[1] : $title;
            $country = trim((string) $basic['PAIS']);
            $match = $venues[self::normalize($venue)] ?? self::conference($venue, $country, $role);
            if ($match === null) {
                continue;
            }

            $reviews[] = $match + ['year' => $year, 'role' => $hasRolePrefix ? $parts[0] : '', 'country' => $country, 'period' => null];
        }

        foreach ($xml->{'DADOS-GERAIS'}->{'ATUACOES-PROFISSIONAIS'}->{'ATUACAO-PROFISSIONAL'} ?? [] as $entry) {
            $venue = Str::squish((string) $entry['NOME-INSTITUICAO']);
            $match = $venues[self::normalize($venue)] ?? self::conference($venue, '', '');
            if ($match === null) {
                continue;
            }

            foreach ($entry->VINCULOS as $link) {
                $role = Str::squish((string) $link['OUTRO-VINCULO-INFORMADO']);
                if (! preg_match(self::REVIEW_ROLE, self::normalize($role))) {
                    $role = Str::squish((string) $link['OUTRO-ENQUADRAMENTO-FUNCIONAL-INFORMADO']);
                }
                $normalizedRole = self::normalize($role);
                $year = self::year((string) $link['ANO-INICIO']);
                if ($year === null || ! preg_match(self::REVIEW_ROLE, $normalizedRole) || Str::contains($normalizedRole, ['projeto', 'fomento'])) {
                    continue;
                }

                $start = self::monthYear((int) $link['MES-INICIO'], $year);
                $endYear = self::year((string) $link['ANO-FIM']);
                $period = $endYear !== null && $endYear >= $year
                    ? $start.' a '.self::monthYear((int) $link['MES-FIM'], $endYear)
                    : 'Início em '.$start;
                // O Lattes pode exportar trilhas de conferência com o rótulo de revisão de periódico.
                $displayRole = $match['type'] === PublisherType::CONFERENCE->value && $normalizedRole === 'revisor de periodico' ? '' : $role;
                $reviews[] = $match + ['year' => $year, 'role' => $displayRole, 'country' => '', 'period' => $period];
            }
        }

        return $reviews;
    }

    /** @return array<string, array{type: string, venue: string}> */
    private static function venues(): array
    {
        $venues = [];
        foreach (config('lattes-review-venues') as $type => $names) {
            foreach ($names as $venue => $aliases) {
                foreach ([$venue, ...$aliases] as $name) {
                    $venues[self::normalize($name)] = ['type' => $type, 'venue' => $venue];
                }
            }
        }

        return $venues;
    }

    private static function conference(string $venue, string $country, string $role): ?array
    {
        $countryKey = self::normalize($country);
        $venueKey = self::normalize($venue);
        $foreign = ! in_array($countryKey, ['', 'brasil', 'brazil', 'br', 'bra', 'nao informado', 'unknown', 'n a'], true);
        $international = preg_match(self::INTERNATIONAL_SCOPE, $venueKey);
        $isConference = preg_match(self::EVENT_TYPE, $venueKey) || Str::contains($role, ['comite de programa', 'program committee', 'programme committee']);

        if ($isConference && ! preg_match('/\b(?:journal|revista|periodico)\b/', $venueKey) && ($foreign || $international)) {
            return ['type' => PublisherType::CONFERENCE->value, 'venue' => $venue];
        }

        return null;
    }

    public static function normalize(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
    }

    private static function year(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value >= 1900 && (int) $value <= now()->year ? (int) $value : null;
    }

    private static function monthYear(int $month, int $year): string
    {
        return $month >= 1 && $month <= 12 ? sprintf('%02d/%04d', $month, $year) : (string) $year;
    }
}
