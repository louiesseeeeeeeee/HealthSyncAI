<?php

namespace App\Support;

class CourseAcronymResolver
{
    public const QC_PROGRAMS = [
        'BSN' => 'BS Nursing',
        'BSMT' => 'BS Medical Technology / Medical Laboratory Science',
        'BSMLS' => 'BS Medical Technology / Medical Laboratory Science',
        'BSRT' => 'BS Radiologic Technology',
        'BSPSYCH' => 'BS Psychology',
        'BSP' => 'BS Psychology',
        'BSPT' => 'BS Physical Therapy',
        'BSPHARMA' => 'BS Pharmacy',
        'BSPH' => 'BS Pharmacy',
        'BSND' => 'BS Nutrition and Dietetics',
        'BSBIO' => 'BS Biology',
        'BSTM' => 'BS Tourism Management',
        'BSHM' => 'BS Hospitality Management',
        'BSIT' => 'BS Information Technology',
        'BSBA' => 'BS Business Administration (Major in Marketing Management)',
        'BSBAMM' => 'BS Business Administration (Major in Marketing Management)',
        'BSREM' => 'BS Real Estate Management',
        'BPA' => 'Bachelor of Public Administration',
    ];

    public const ANTIPOLO_PROGRAMS = [
        'BSN' => 'BS Nursing',
        'BSA' => 'BS Accountancy',
        'BSBA' => 'BS Business Administration (Major in Marketing Management)',
        'BSBAMM' => 'BS Business Administration (Major in Marketing Management)',
        'BSREM' => 'BS Real Estate Management',
        'BSIT' => 'BS Information Technology (Specialized in Cyber Security)',
        'BSITCS' => 'BS Information Technology (Specialized in Cyber Security)',
        'BSEMC' => 'BS Entertainment and Multimedia Computing (Major in Game Development)',
        'BSEMCGD' => 'BS Entertainment and Multimedia Computing (Major in Game Development)',
        'BSTM' => 'BS Tourism Management',
        'BSHM' => 'BS Hospitality Management',
        'BSCRIM' => 'BS Criminology',
        'BACOMM' => 'BA Communication',
        'BAC' => 'BA Communication',
    ];

    public static function programsForCampus(?string $campus = null): array
    {
        $raw = strtoupper(trim((string) ($campus ?? '')));
        if (str_starts_with($raw, 'A')) {
            return self::ANTIPOLO_PROGRAMS;
        }
        if ($raw === 'QC' || str_contains($raw, 'QUEZON')) {
            return self::QC_PROGRAMS;
        }

        return array_merge(self::QC_PROGRAMS, self::ANTIPOLO_PROGRAMS);
    }

    public static function toShortDegreePrefix(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $trimmed = (string) preg_replace('/^Bachelor\s+of\s+Science\s+(?:in\s+)?/i', 'BS ', $trimmed);
        $trimmed = (string) preg_replace('/^Bachelor\s+of\s+Arts\s+(?:in\s+)?/i', 'BA ', $trimmed);

        return trim((string) preg_replace('/\s+/', ' ', $trimmed));
    }

    public static function resolve(?string $input, ?string $campus = null): ?string
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $shortened = self::toShortDegreePrefix($trimmed) ?? $trimmed;
        $key = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $shortened));
        $campusMap = self::programsForCampus($campus);

        if (isset($campusMap[$key])) {
            return $campusMap[$key];
        }

        $allMap = array_merge(self::QC_PROGRAMS, self::ANTIPOLO_PROGRAMS);
        if (isset($allMap[$key])) {
            return $allMap[$key];
        }

        foreach ($campusMap as $acronym => $fullName) {
            if (
                strcasecmp($shortened, $fullName) === 0 ||
                strcasecmp($trimmed, $fullName) === 0 ||
                str_starts_with(strtoupper($shortened), $acronym . ' ')
            ) {
                return $fullName;
            }
        }

        foreach (array_unique(array_values($campusMap)) as $fullName) {
            $baseTitle = trim((string) preg_replace('/\s*\(.*?\)\s*/', '', $fullName));
            if (strcasecmp($shortened, $baseTitle) === 0) {
                return $fullName;
            }
        }

        foreach (array_unique(array_values($allMap)) as $fullName) {
            $baseTitle = trim((string) preg_replace('/\s*\(.*?\)\s*/', '', $fullName));
            if (strcasecmp($shortened, $fullName) === 0 || strcasecmp($shortened, $baseTitle) === 0) {
                return $fullName;
            }
        }

        return $shortened;
    }

    /**
     * @return list<string>
     */
    public static function searchVariants(string $term, ?string $campus = null): array
    {
        $clean = trim($term);
        if ($clean === '') {
            return [];
        }

        $variants = [$clean];
        $shortened = self::toShortDegreePrefix($clean) ?? $clean;
        $variants[] = $shortened;

        $resolved = self::resolve($clean, $campus);
        if ($resolved !== null) {
            $variants[] = $resolved;
            $baseTitle = trim((string) preg_replace('/\s*\(.*?\)\s*/', '', $resolved));
            $variants[] = $baseTitle;
        }

        $needleKey = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $clean));
        $needleLower = mb_strtolower($shortened);

        foreach ([self::QC_PROGRAMS, self::ANTIPOLO_PROGRAMS] as $map) {
            foreach ($map as $acronym => $fullName) {
                $fullLower = mb_strtolower($fullName);
                $acrLower = mb_strtolower($acronym);

                if (
                    $needleKey === $acronym ||
                    str_contains($fullLower, $needleLower) ||
                    str_contains($needleLower, $acrLower) ||
                    ($resolved !== null && strcasecmp($resolved, $fullName) === 0)
                ) {
                    $variants[] = $acronym;
                    $variants[] = $fullName;
                    $variants[] = trim((string) preg_replace('/\s*\(.*?\)\s*/', '', $fullName));

                    if (str_starts_with($fullName, 'BS ')) {
                        $rest = substr($fullName, 3);
                        $variants[] = 'Bachelor of Science in ' . $rest;
                        $variants[] = 'Bachelor of Science ' . $rest;
                    } elseif (str_starts_with($fullName, 'BA ')) {
                        $rest = substr($fullName, 3);
                        $variants[] = 'Bachelor of Arts in ' . $rest;
                        $variants[] = 'Bachelor of Arts ' . $rest;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter(array_map('trim', $variants))));
    }

    public static function aiPromptContext(): string
    {
        return "Official WCC Programs & Acronyms (always normalize acronyms or 'Bachelor of Science/Arts' to the exact campus program name):\n"
            . "QC Campus: BSN = BS Nursing; BSMT / BSMLS = BS Medical Technology / Medical Laboratory Science; BSRT = BS Radiologic Technology; BSPSYCH / BSP = BS Psychology; BSPT = BS Physical Therapy; BSPHARMA / BSPH = BS Pharmacy; BSND = BS Nutrition and Dietetics; BSBIO = BS Biology; BSTM = BS Tourism Management; BSHM = BS Hospitality Management; BSIT = BS Information Technology; BSBA / BSBA-MM = BS Business Administration (Major in Marketing Management); BSREM = BS Real Estate Management; BPA = Bachelor of Public Administration.\n"
            . "Antipolo Campus: BSN = BS Nursing; BSA = BS Accountancy; BSBA / BSBA-MM = BS Business Administration (Major in Marketing Management); BSREM = BS Real Estate Management; BSIT / BSIT-CS = BS Information Technology (Specialized in Cyber Security); BSEMC / BSEMC-GD = BS Entertainment and Multimedia Computing (Major in Game Development); BSTM = BS Tourism Management; BSHM = BS Hospitality Management; BSCRIM = BS Criminology; BACOMM / BAC = BA Communication.";
    }
}
