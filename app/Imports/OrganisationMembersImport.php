<?php

namespace App\Imports;

use App\Models\Member;
use App\Models\MemberAccount;
use App\Models\OrganisationAccount;
use App\Models\OrganisationFileImport;
use App\Models\OrganisationMember;
use App\Models\OrganisationMemberCategory;
use App\Models\OrganisationMemberImport;
use App\Models\OrganisationSetting;
use App\Models\OrganisationSettingType;
use App\Notifications\MembershipImported;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\ImportFailed;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Propaganistas\LaravelPhone\PhoneNumber;
use romanzipp\QueueMonitor\Traits\IsMonitored;
use Illuminate\Support\Str;

class OrganisationMembersImport implements ToModel, WithHeadingRow, WithChunkReading, WithEvents, WithHeadings, ShouldQueue
{

    use Importable, SerializesModels, IsMonitored;

    protected ?array $customFieldNames = null;

    public function __construct(
        public OrganisationFileImport $fileImport,
        public MemberAccount $memberAccount
    ) {}

    public function chunkSize(): int
    {
        return 1000;
    }

    /**
    * @param array $row
    *
    * @return \Illuminate\Database\Eloquent\Model|null
    */
    public function model(array $row)
    {
        $newMembership = null;
        $member = $this->retrieveOrCreateMember($row);
        $customAttributes = $this->extractCustomAttributes($row);

        $existingMembership = OrganisationMember::active()->approved()->where([
            'organisation_id' => $this->fileImport->organisation_id,
            'member_id' => $member->id
        ])->first();

        if( $existingMembership ) {
            $this->updateMembershipCustomAttributes($existingMembership, $customAttributes);
            $this->fileImport->records_existing += 1;
            $this->recordMemberImport($existingMembership, 'existing');

        } else if( $member->wasRecentlyCreated ) {
            $this->fileImport->records_imported += 1;
            $newMembership = $this->makeModel($row, $member);
            $this->recordMemberImport($newMembership, 'imported');

        } else if( !$member->wasRecentlyCreated ) {
            $this->fileImport->records_linked += 1;
            $newMembership = $this->makeModel($row, $member);
            $this->recordMemberImport($newMembership, 'linked');
        }

        $this->fileImport->save();

        return $existingMembership ?? $newMembership;
    }

    public function headings(): array
    {
        $customFields = $this->getCustomFieldNamesForOrganisation();

        return array_merge([
            'membership_id',
            'title',
            'other_names',
            'surname',
            'date_of_birth',
            'mobile_number',
            'email',    
            'place_of_work',
            'occupation',
            'marital_status',
            'gender',
            'address',
            'nationality',
            'place_of_birth',
            'category_name'
        ], $customFields);
    }


    public function makeModel($row, $member) {
        $defaultCategory = OrganisationMemberCategory::where('default', 1)->first();
        
        $category = OrganisationMemberCategory::where([
            'organisation_id' => $this->fileImport->organisation_id,
            'name' => $row['category_name']
        ])->first();

        $orgAccount = OrganisationAccount::where([
            'member_account_id' => $this->fileImport->member_account_id,
            'organisation_id' => $this->fileImport->organisation_id
        ])->first();

        return OrganisationMember::create([
            'organisation_id' => $this->fileImport->organisation_id,
            'organisation_member_category_id' => $category ? $category->id : $defaultCategory->id,
            'organisation_no' => $row['membership_id'],
            'member_id' => $member->id,
            'approved' => 1,
            'approved_by' => $orgAccount ? $orgAccount->id : null,
            'custom_attributes' => $this->extractCustomAttributes($row),
        ]);
    }

    private function getCustomFieldNamesForOrganisation(): array
    {
        if( $this->customFieldNames !== null ) {
            return $this->customFieldNames;
        }

        $customFieldSetting = OrganisationSetting::where([
            'organisation_setting_type_id' => OrganisationSettingType::CUSTOM_FIELDS,
            'organisation_id' => $this->fileImport->organisation_id
        ])->latest()->first();

        if( !$customFieldSetting?->value ) {
            $this->customFieldNames = [];
            return $this->customFieldNames;
        }

        $decoded = json_decode($customFieldSetting->value, true);

        if( !is_array($decoded) ) {
            $this->customFieldNames = [];
            return $this->customFieldNames;
        }

        $fieldDefinitions = $decoded['fields'] ?? $decoded;

        if( !is_array($fieldDefinitions) ) {
            $this->customFieldNames = [];
            return $this->customFieldNames;
        }

        $names = [];

        foreach( $fieldDefinitions as $fieldDefinition ) {
            if( is_string($fieldDefinition) && trim($fieldDefinition) !== '' ) {
                $names[] = trim($fieldDefinition);
                continue;
            }

            if( !is_array($fieldDefinition) ) {
                continue;
            }

            $name = $fieldDefinition['name']
                ?? $fieldDefinition['label']
                ?? $fieldDefinition['key']
                ?? $fieldDefinition['field_name']
                ?? null;

            if( is_string($name) && trim($name) !== '' ) {
                $names[] = trim($name);
            }
        }

        $this->customFieldNames = array_values(array_unique($names));

        return $this->customFieldNames;
    }

    private function extractCustomAttributes(array $row): array
    {
        $customFieldNames = $this->getCustomFieldNamesForOrganisation();

        if( empty($customFieldNames) ) {
            return [];
        }

        $normalizedRow = [];
        foreach( $row as $key => $value ) {
            $normalizedRow[$this->normalizeFieldKey($key)] = $value;
        }

        $attributes = [];
        foreach( $customFieldNames as $customFieldName ) {
            $normalizedFieldName = $this->normalizeFieldKey($customFieldName);

            if( !array_key_exists($normalizedFieldName, $normalizedRow) ) {
                continue;
            }

            $value = $normalizedRow[$normalizedFieldName];

            if( $this->isEmptyImportedValue($value) ) {
                continue;
            }

            $attributes[$customFieldName] = is_string($value) ? trim($value) : $value;
        }

        return $attributes;
    }

    private function normalizeFieldKey(?string $key): string
    {
        return Str::of((string) $key)
            ->lower()
            ->trim()
            ->replace('-', '_')
            ->replace(' ', '_')
            ->replaceMatches('/[^a-z0-9_]/', '')
            ->toString();
    }

    private function isEmptyImportedValue($value): bool
    {
        if( $value === null ) {
            return true;
        }

        if( is_string($value) ) {
            return trim($value) === '';
        }

        if( is_array($value) ) {
            return empty($value);
        }

        return false;
    }

    private function updateMembershipCustomAttributes(OrganisationMember $membership, array $customAttributes): void
    {
        if( empty($customAttributes) ) {
            return;
        }

        $existingAttributes = is_array($membership->custom_attributes) ? $membership->custom_attributes : [];
        $membership->custom_attributes = array_merge($existingAttributes, $customAttributes);
        $membership->save();
    }

    public function retrieveOrCreateMember($row) {
        $dob = isset($row['date_of_birth']) && !empty($row['date_of_birth'])
            ? Date::excelToDateTimeObject($row['date_of_birth'])->format('Y-m-d') 
            : null;

        $mobileNumber = $this->phoneNumberToE164($row['mobile_number']);

        return Member::firstOrCreate([
            'last_name' => $row['surname'],
            'mobile_number' => $mobileNumber,
            'email' => $row['email'],
            'dob' => $dob,
        ],
        [
            'title' => $row['title'],
            'first_name' => $row['other_names'],
            'last_name' => $row['surname'],
            'mobile_number' => $mobileNumber,
            'email' => $row['email'],
            'business_name' => $row['place_of_work'],
            'occupation' => $row['occupation'],
            'marital_status' => $row['marital_status'],
            'gender' => $row['gender'],
            'dob' => $dob,
            'address' => $row['address'],
            'nationality' => $row['nationality'],
            'place_of_birth' => isset($row['place_of_birth']) ? $row['place_of_birth'] : null,
        ]);
    }

    function phoneNumberToE164($phoneNumber, $country = 'GH') {
        try {
            return (string) PhoneNumber::make($phoneNumber)->ofCountry($country)->formatE164();
        } catch(Exception $e) {
            return $phoneNumber;
        }
    }

    public function registerEvents(): array
    {
        return [
            AfterImport::class => function(AfterImport $event) {
                $this->fileImport->import_status = 'completed';
                $this->fileImport->save();
                $this->memberAccount->notify(new MembershipImported($this->fileImport));
            },

            ImportFailed::class => function(ImportFailed $event) {
                $this->fileImport->import_status = 'failed';
                $this->fileImport->save();
                $this->memberAccount->notify(new MembershipImported($this->fileImport, 'Failed'));
            },
        ];
    }

    public function recordMemberImport(OrganisationMember $membership, string $importType) {
        return OrganisationMemberImport::create([
            'organisation_id' => $this->fileImport->organisation_id,
            'organisation_file_import_id' => $this->fileImport->id,
            'organisation_member_id' => $membership->id,
            'import_type' => $importType
        ]);
    }
}
