<?php

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use Webwizardsusa\Tus\Filament\Forms\Components\TusUpload;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tests\Fixtures\Document;
use Webwizardsusa\Tus\Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    if (! TestCase::hasFilament()) {
        $this->markTestSkipped('Filament is not installed.');
    }
});

if (class_exists(Component::class) && interface_exists(HasSchemas::class)) {
    class TusUploadDocumentForm extends Component implements HasActions, HasSchemas
    {
        use InteractsWithActions;
        use InteractsWithSchemas;

        public Document $document;

        public bool $filepond = false;

        /**
         * @var array<string, mixed> | null
         */
        public ?array $data = [];

        public function mount(): void
        {
            $this->form->fill($this->document->attributesToArray());
        }

        public function form(Schema $schema): Schema
        {
            return $schema
                ->components([
                    TusUpload::make('attachment')->profile('documents')->disk('files')->directory('notes'),
                    TusUpload::make('attachments')->profile('documents')->disk('files')->directory('notes')->multiple()->reorderable()->filepond($this->filepond),
                ])
                ->model($this->document)
                ->statePath('data');
        }

        public function save(): void
        {
            $this->document->update($this->form->getState());
        }

        public function render(): string
        {
            return '<div>{{ $this->form }}</div>';
        }
    }
}

it('Claims a Complete Upload onto the field\'s disk and saves its path', function (): void {
    Storage::fake('files');
    Str::createRandomStringsUsing(fn (): string => 'random');
    $user = $this->makeUser();
    $this->actingAs($user);
    $upload = $this->makeUpload($user);
    $document = Document::query()->create();

    Livewire::test(TusUploadDocumentForm::class, ['document' => $document])
        ->set('data.attachment', ['new' => "tus:{$upload->getKey()}"])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->refresh()->attachment)->toBe('notes/random.txt');
    Storage::disk('files')->assertExists('notes/random.txt', 'hello world');
    expect(Upload::query()->count())->toBe(0);

    Str::createRandomStringsNormally();
});

it('saves multiple files as a list in the field\'s order, keeping stored ones', function (): void {
    Storage::fake('files');
    Str::createRandomStringsUsing(fn (): string => 'random');
    $user = $this->makeUser();
    $this->actingAs($user);
    $upload = $this->makeUpload($user);
    $document = Document::query()->create(['attachments' => ['notes/old.txt']]);

    Livewire::test(TusUploadDocumentForm::class, ['document' => $document])
        ->set('data.attachments', ['new' => "tus:{$upload->getKey()}", 'old' => 'notes/old.txt'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->refresh()->attachments)->toBe(['notes/random.txt', 'notes/old.txt']);

    Str::createRandomStringsNormally();
});

it('refuses to save someone else\'s Upload', function (): void {
    Storage::fake('files');
    $upload = $this->makeUpload($this->makeUser());
    $this->actingAs($this->makeUser());
    $document = Document::query()->create();

    Livewire::test(TusUploadDocumentForm::class, ['document' => $document])
        ->set('data.attachment', ['new' => "tus:{$upload->getKey()}"])
        ->call('save')
        ->assertHasFormErrors(['attachment']);

    expect($document->refresh()->attachment)->toBeNull();
    expect(Upload::query()->count())->toBe(1);
});

it('describes the record\'s stored files but not paths added to the state', function (): void {
    Storage::fake('files');
    Storage::disk('files')->put('notes/old.txt', 'old');
    Storage::disk('files')->put('secret/other.txt', 'secret');
    $this->actingAs($this->makeUser());
    $document = Document::query()->create(['attachments' => ['notes/old.txt']]);

    $component = Livewire::test(TusUploadDocumentForm::class, ['document' => $document])
        ->set('data.attachments', ['old' => 'notes/old.txt', 'tampered' => 'secret/other.txt']);

    $files = $component->instance()->form->getFlatFields()['attachments']->getFilesForDisplay();

    expect($files)->sequence(
        fn ($file) => $file->key->toBe('old')->name->toBe('old.txt')->url->toStartWith('http://localhost/notes/old.txt')->size->toBe(3)->type->toBe('text/plain'),
        fn ($file) => $file->key->toBe('tampered')->name->toBe('other.txt')->url->toBeNull()->size->toBeNull()->type->toBeNull(),
    );
});

it('renders FilePond inside Filament\'s file upload wrapper when asked', function (): void {
    $this->actingAs($this->makeUser());
    $document = Document::query()->create();

    Livewire::test(TusUploadDocumentForm::class, ['document' => $document, 'filepond' => true])
        ->assertSee('laravel-tus/components/tus-upload-filepond.js', escape: false)
        ->assertSee('fi-fo-file-upload fi-fo-tus-upload-filepond', escape: false)
        ->assertSee('laravel-tus/components/tus-upload.js', escape: false);
});
