<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\DocumentField;
use App\Models\Reservation;
use App\Models\User;
use App\Rules\ResidentIdentityRules;
use Carbon\CarbonImmutable;

/** Values ng system fields ng certificate (pangalan, edad, address, petsa, officials). */
class DocumentSystemFields
{
    public const ISSUE_POLICY = 'finalization_v1';

    /** New mappings use Sitio. Keep the old alias selectable when editing that field. */
    public static function mappingLabels(?DocumentField $editing = null): array
    {
        $labels = DocumentField::SYSTEM_LABELS;
        if ($editing?->field_name !== 'resident_address_zone_purok') {
            unset($labels['resident_address_zone_purok']);
        }
        if (ResidentIdentityRules::sitioMode()) {
            $labels['resident_address_street'] = 'Street / Landmark';
        }

        return $labels;
    }

    /** Iba't ibang format ng petsa para sa certificate. */
    public function dates(string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');
        if (! $day || $day->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException('Invalid document issue date.');
        }

        return ['date_issued' => $date, 'document_date_full' => $day->format('F j, Y'),
            'document_day' => $day->day, 'document_day_ordinal' => $day->format('jS'),
            'document_month' => $day->format('F'), 'document_month_number' => $day->month,
            'document_month_abbreviated' => $day->format('M'), 'document_year' => $day->year];
    }

    /** Ang birthday sa Feb 29 ay nadadagdagan ng edad sa March 1 kapag hindi leap year. */
    public function age(?string $birthdate, string $reference): ?int
    {
        if ($birthdate === null) {
            return null;
        }
        try {
            $birth = CarbonImmutable::createFromFormat('!Y-m-d', $birthdate, 'Asia/Manila');
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $reference, 'Asia/Manila');
            if (! $birth || ! $day || $birth->format('Y-m-d') !== $birthdate || $day->format('Y-m-d') !== $reference || $birth->greaterThan($day)) {
                return null;
            }

            return $day->year - $birth->year - ($day->format('m-d') < $birth->format('m-d') ? 1 : 0);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** True kapag may field na gumagamit ng issue date. */
    public function usesIssueDate(Reservation $reservation): bool
    {
        return ($reservation->resident_snapshot['_document_issue_policy'] ?? null) === self::ISSUE_POLICY;
    }

    /** Sample values para sa designer. */
    public function samples(): array
    {
        $date = now('Asia/Manila')->toDateString();

        return [...$this->dates($date), 'resident_name' => 'Juan Santos Dela Cruz Jr.', 'resident_first_name' => 'Juan',
            'resident_middle_name' => 'Santos', 'resident_last_name' => 'Dela Cruz', 'resident_suffix' => 'Jr.',
            'resident_birthdate' => '2000-02-29', 'resident_age' => $this->age('2000-02-29', $date),
            'resident_address' => '12, Main Road, Hulo, '.ResidentIdentity::LOCALITY,
            'resident_house_unit_number' => '12', 'resident_address_street' => 'Main Road',
            'resident_address_zone_purok' => 'Hulo', 'resident_sitio' => 'Hulo', 'resident_contact' => '0912 345 6789',
            'resident_civil_status' => 'Single', 'resident_occupation' => 'Teacher',
            'barangay_name' => 'Barangay Calayo', 'municipality_name' => 'Nasugbu', 'province_name' => 'Batangas',
            'punong_barangay_name' => 'Maria Reyes Santos', 'barangay_secretary_name' => 'Ana Cruz Villanueva',
            'prepared_by_name' => 'Jose Ramos Garcia'];
    }

    /**
     * Values ng office fields sa preview at finalization: officials na naka-save sa Settings at ang admin na naghahanda
     * (blangko sa sariling preview ng resident). Yung ginagamit lang ng request ang ibinabalik.
     */
    public function office(array $usedNames, ?User $preparer): array
    {
        $used = array_values(array_intersect(DocumentField::OFFICE_FIELDS, $usedNames));
        if ($used === []) {
            return [];
        }
        $values = [...BarangaySetting::officialNames(),
            'prepared_by_name' => $preparer?->role === UserRole::Admin ? $preparer->full_name : null];

        return array_intersect_key($values, array_flip($used));
    }

    /** Labels ng officials na kailangan ng request pero wala pang naka-set sa Settings. */
    public function missingOfficials(array $usedNames): array
    {
        if (array_intersect(array_keys(BarangaySetting::OFFICIALS), $usedNames) === []) {
            return [];
        }
        $names = BarangaySetting::officialNames();

        return collect(BarangaySetting::OFFICIALS)->filter(fn ($label, $key) => in_array($key, $usedNames, true) && $names[$key] === null)
            ->values()->all();
    }
}
