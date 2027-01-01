<?php
declare(strict_types=1);

namespace Bexio\Resources\Contacts\Contacts;

use Bexio\Resources\Contacts\Contacts\Enums\ContactType;
use Bexio\Resources\Contacts\Contacts\Requests\BulkCreateContactsRequest;
use Bexio\Resources\Contacts\Contacts\Requests\CreateContactRequest;
use Bexio\Resources\Contacts\Contacts\Requests\DeleteContactRequest;
use Bexio\Resources\Contacts\Contacts\Requests\GetContactRequest;
use Bexio\Resources\Contacts\Contacts\Requests\GetContactsRequest;
use Bexio\Resources\Contacts\Contacts\Requests\RestoreContactRequest;
use Bexio\Resources\Contacts\Contacts\Requests\UpdateContactRequest;
use Bexio\Resources\Resource;
use Bexio\Support\Concerns\HasOfficeLink;
use Spatie\LaravelData\Attributes\MapInputName;

/**
 * @method ContactQueryBuilder query()
 */
class Contact extends Resource
{
    use HasOfficeLink;

    const INDEX_REQUEST = GetContactsRequest::class;
    const SHOW_REQUEST = GetContactRequest::class;
    const CREATE_REQUEST = CreateContactRequest::class;
    const UPDATE_REQUEST = UpdateContactRequest::class;
    const DELETE_REQUEST = DeleteContactRequest::class;
    const QUERY_BUILDER = ContactQueryBuilder::class;

    public const SHOW_URL = '/index.php/kontakt/show/id/{id}';

    public ?string $updated_at;
    public ?string $profile_image;

    /** @deprecated Retained for legacy API responses. */
    public ?bool $is_lead = null;

    /** @deprecated use street_name, house_number, address_addition instead. This property is not included in the create and update requests. */
    public ?string $address;

    public function __construct(
        public int|ContactType $contact_type_id = ContactType::COMPANY,
        public ?int $id = null,
        public ?string $nr = null,
        public ?string $name_1 = null,
        public ?string $name_2 = null,
        public ?int $salutation_id = null,
        public ?string $salutation_form = null,
        #[MapInputName('title_id')]
        public ?int $titel_id = null,
        public ?string $birthday = null,
        public ?string $street_name = null,
        public ?string $house_number = null,
        public ?string $address_addition = null,
        public ?string $postcode = null,
        public ?string $city = null,
        public ?int $country_id = null,
        public ?string $mail = null,
        public ?string $mail_second = null,
        public ?string $phone_fixed = null,
        public ?string $phone_fixed_second = null,
        public ?string $phone_mobile = null,
        public ?string $fax = null,
        public ?string $url = null,
        public ?string $skype_name = null,
        public ?string $remarks = null,
        public ?int $language_id = null,


        public ?string $contact_group_ids = null,
        public ?string $contact_branch_ids = null,
        public int $user_id = 1,
        public int $owner_id = 1,

    ) {
    }

    public static function prepareForPipeline(array $properties): array
    {
        // Fetched contacts have 0 for "no salutation", but Bexio accepts only null for it on write.
        if (($properties['salutation_id'] ?? null) === 0) {
            $properties['salutation_id'] = null;
        }

        return parent::prepareForPipeline($properties);
    }

    public function toApi(): array
    {
        return $this->except('id', 'updated_at', 'profile_image', 'address', 'is_lead')->toArray();
    }

    /**
     * Bulk create contacts
     */
    public static function bulkCreate(array $contacts, \Bexio\BexioClient $client): array
    {
        $request = new BulkCreateContactsRequest($contacts);
        $response = $client->send($request);
        return $request->createDtoFromResponse($response);
    }

    /**
     * Restore an archived contact
     */
    public function restore(): array
    {
        $request = new RestoreContactRequest($this->id);
        $response = $this->client()->send($request);
        return $request->createDtoFromResponse($response);
    }
}
