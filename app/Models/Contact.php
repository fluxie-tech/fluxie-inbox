<?php

namespace App\Models;

use App\Events\ContactUpdated;
use App\Policies\ContactPolicy;
use App\Settings\GoogleSettings;
use App\Support\AccentFold;
use App\Support\PhoneFormat;
use Carbon\CarbonImmutable;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

use function addcslashes;
use function array_filter;
use function array_keys;
use function in_array;
use function preg_match;
use function sha1;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * @property int $id
 * @property string|null $wa_id
 * @property string|null $lid
 * @property string|null $name
 * @property string|null $nickname
 * @property string|null $phone2
 * @property string|null $email
 * @property string|null $company
 * @property string|null $job_title
 * @property string|null $address
 * @property string|null $notes
 * @property CarbonImmutable|null $birthday
 * @property list<string>|null $urls
 * @property string|null $name_source
 * @property CarbonImmutable|null $edited_at
 * @property string|null $avatar_url
 * @property CarbonImmutable|null $avatar_checked_at
 * @property string|null $google_resource_name
 * @property string|null $google_etag
 * @property string|null $google_payload_hash
 * @property CarbonImmutable|null $google_synced_at
 * @property CarbonImmutable|null $google_attempted_at
 * @property CarbonImmutable|null $google_auto_at
 * @property CarbonImmutable|null $google_pulled_at
 * @property bool $google_link_only
 * @property string|null $google_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'wa_id', 'lid', 'name', 'name_source', 'nickname', 'phone2', 'email', 'company', 'job_title', 'address', 'notes', 'birthday', 'urls', 'edited_at',
    'google_resource_name', 'google_etag', 'google_payload_hash', 'google_synced_at', 'google_attempted_at', 'google_error',
])]
#[UsePolicy(ContactPolicy::class)]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    /** A foto não é guardada aqui: só a URL do CDN vive em `avatar_url`; a tela a recebe pela rota que a repassa sem gravar. */
    public function avatarUrl(): ?string
    {
        $url = $this->avatar_url;

        return $url === null ? null : route('avatar', ['contacts', $this->id, 'v' => substr(sha1($url), 0, 10)]);
    }

    protected static function booted(): void
    {
        // `updated_at` tem resolução de 1 s. Uma edição no mesmo segundo do último envio ao Google ficaria igual a ele e a
        // varredura não a veria; então a edição fica sempre ao menos 1 s à frente. O próprio envio grava os dois juntos.
        static::updating(function (Contact $contact): void {
            $synced = $contact->google_synced_at;

            if ($synced !== null && ! $contact->isDirty(['google_synced_at', 'updated_at']) && ! now()->startOfSecond()->gt($synced)) {
                $contact->updated_at = $synced->addSecond();
            }
        });

        // Aviso às telas de toda gravação pelo modelo; colunas de controle (Google, checagem da foto) ficam mudas. Quem grava sem
        // gancho avisa por conta própria (FillContactName, GoogleToContact). PurgeMediaCommand (limpeza em massa) não avisa de propósito.
        static::created(fn (Contact $contact) => ContactUpdated::dispatch($contact->id));

        static::updated(function (Contact $contact): void {
            $visible = array_filter(
                array_keys($contact->getChanges()),
                fn (string $column) => ! in_array($column, ['updated_at', 'avatar_checked_at'], true) && ! str_starts_with($column, 'google_'),
            );

            if ($visible !== []) {
                ContactUpdated::dispatch($contact->id);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'urls' => 'array',
            'edited_at' => 'datetime',
            'google_synced_at' => 'datetime',
            'google_attempted_at' => 'datetime',
            'google_auto_at' => 'datetime',
            'google_pulled_at' => 'datetime',
            'google_link_only' => 'boolean',
            'avatar_checked_at' => 'datetime',
        ];
    }

    /**
     * Busca por nome, apelido, e-mail, empresa e, se o termo parece telefone, pelos dígitos do `wa_id`.
     * `%` e `_` digitados valem como texto, não como curinga.
     *
     * @param  Builder<Contact>  $query
     */
    protected function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = preg_match('/^[\d\s()+-]+$/', $term) === 1 ? Str::numbers($term) : '';

        $query->where(function (Builder $query) use ($like, $digits): void {
            $term = AccentFold::sql('?');

            $query->whereRaw(AccentFold::sql('name')." like {$term}", [$like])
                ->orWhereRaw(AccentFold::sql('nickname')." like {$term}", [$like])
                ->orWhereRaw('email ilike ?', [$like])
                ->orWhereRaw(AccentFold::sql('company')." like {$term}", [$like]);

            if (strlen($digits) >= 3) {
                $query->orWhereRaw('wa_id like ?', ['%'.$digits.'%']);
            }
        });
    }

    /**
     * Editado (ou marcado para o cadastro automático, ainda não espelhado e com a chave ligada), com como ser achado no Google (telefone do WhatsApp ou e-mail) e ainda não enviado, ou alterado depois do último
     * envio. O envio grava `google_synced_at` e `updated_at` no mesmo instante; qualquer edição posterior desfaz a igualdade.
     *
     * @param  Builder<Contact>  $query
     */
    protected function scopePendingGoogle(Builder $query): void
    {
        $auto = GoogleSettings::autoCreate();

        $query->where(fn (Builder $query) => $query->whereNotNull('edited_at')
            ->when($auto, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->whereNotNull('google_auto_at')->whereNull('google_resource_name'))))
            ->where(fn (Builder $query) => $query->where('wa_id', 'like', '%@c.us')->orWhereNotNull('email'))
            ->where(fn (Builder $query) => $query->whereNull('google_synced_at')->orWhereColumn('updated_at', '>', 'google_synced_at'));
    }

    /** Nome do contato ou, sem nome, o telefone em formato humano. */
    public function label(): string
    {
        $name = trim($this->name ?? '');

        return $name !== '' ? $name : $this->phoneLabel();
    }

    /** O chat do contato no WAHA: o `wa_id` ou, sem ele, o `lid`. */
    public function chatId(): string
    {
        return $this->wa_id ?? $this->lid ?? '';
    }

    public function phoneLabel(): string
    {
        return PhoneFormat::display($this->wa_id);
    }

    /**
     * Etiquetas do contato (escopo `contato`). Aplicar ou tirar usa só `attach`/`detach`: o contato não é tocado
     * (`updated_at`, `edited_at`) e o Google não é reenviado.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tag');
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
