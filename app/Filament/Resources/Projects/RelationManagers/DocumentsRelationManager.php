<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Document\Models\ProjectDocument;
use App\Enums\PartnerPermission;
use App\Filament\Support\EvidenceUploads;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Reports, photographs, permits and test results.
 *
 * A document is either a link or an upload. Most existing evidence
 * already lives in Drive, so linking avoids moving it; anything that
 * only exists on someone's machine gets uploaded instead.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    /** A partner login sees this tab only if it is ticked on the login. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewTab', [$ownerRecord, PartnerPermission::ViewDocuments]) ?? false;
    }

    /** Every working role files evidence; a Viewer and Finance only read it. */
    private static function canChange(): bool
    {
        return auth()->user()?->role?->worksOnProjects() ?? false;
    }

    /**
     * Changing or removing a document already filed. Engineering evidence
     * (filed from a stage) and anything on a finished well is for those who
     * run projects or sign engineering; other roles, such as Donor Care,
     * may correct only what they filed themselves (the
     * workbook: Donor Care "do not edit technical source records").
     */
    private function mayAlter(ProjectDocument $record): bool
    {
        $role = auth()->user()?->role;

        if ($role === null || ! $role->worksOnProjects() || $this->getOwnerRecord()->isArchived()) {
            return false;
        }

        if ($role->managesProjects() || $role->approvesEngineering()) {
            return true;
        }

        return $record->engineering_stage_id === null
            && ! $this->getOwnerRecord()->status->isTerminal()
            && (int) $record->added_by === (int) auth()->id();
    }

    /**
     * Filament makes a tab read-only on a view page, and the edit page is
     * for Operations alone, which left Finance, Engineering and the other
     * working roles with no way to add a row. Each action here carries its
     * own role check, so the tab is left open and those decide.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),

            Select::make('type')
                ->options([
                    'report' => 'Report',
                    'photo' => 'Photograph',
                    'video' => 'Video',
                    'test_result' => 'Test result',
                    'permit' => 'Permit',
                    'contract' => 'Contract',
                    'other' => 'Other',
                ])
                ->default('report')
                ->required(),

            Select::make('engineering_stage_id')
                ->label('Stage')
                ->options(fn (): array => $this->getOwnerRecord()
                    ->engineeringStages()
                    ->get()
                    ->mapWithKeys(fn ($s) => [$s->id => $s->stage->label()])
                    ->all())
                ->searchable()
                ->placeholder('Applies to the whole project'),

            Radio::make('source')
                ->label('How is it stored?')
                ->options([
                    ProjectDocument::SOURCE_LINK => 'A link (Drive, or anywhere else)',
                    ProjectDocument::SOURCE_UPLOAD => 'Upload the file',
                ])
                ->default(ProjectDocument::SOURCE_LINK)
                ->live()
                ->required()
                ->columnSpanFull(),

            TextInput::make('url')
                ->label('Link')
                ->url()
                // The link is opened from the Documents tab, so javascript:
                // or file: here would run or leak on whoever clicks it.
                ->rule('url:http,https')
                ->maxLength(2048)
                ->columnSpanFull()
                ->visible(fn (callable $get): bool => $get('source') === ProjectDocument::SOURCE_LINK)
                ->required(fn (callable $get): bool => $get('source') === ProjectDocument::SOURCE_LINK),

            FileUpload::make('file_path')
                ->label('File')
                // Private: opened only through the signed-in route.
                ->disk('local')
                ->directory('project-documents')
                ->acceptedFileTypes(EvidenceUploads::ACCEPTED_TYPES)
                ->rule(EvidenceUploads::extensionRule())
                ->maxSize(EvidenceUploads::MAX_KILOBYTES)
                ->columnSpanFull()
                ->visible(fn (callable $get): bool => $get('source') === ProjectDocument::SOURCE_UPLOAD)
                ->required(fn (callable $get): bool => $get('source') === ProjectDocument::SOURCE_UPLOAD),

            DatePicker::make('document_date')->label('Dated'),

            Textarea::make('note')->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->wrap(),

                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state
                        ? str($state)->headline()->toString() : '—'),

                TextColumn::make('source')
                    ->label('Stored')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === ProjectDocument::SOURCE_UPLOAD
                        ? 'Uploaded' : 'Linked')
                    ->color(fn (?string $state): string => $state === ProjectDocument::SOURCE_UPLOAD
                        ? 'success' : 'info'),

                TextColumn::make('engineeringStage.stage')
                    ->label('Stage')
                    ->formatStateUsing(fn ($state): string => $state?->label() ?? 'Whole project')
                    ->wrap()
                    ->toggleable(),

                TextColumn::make('document_date')->label('Dated')->date('d M Y')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add document')
                    ->visible(fn (): bool => self::canChange() && ! $this->getOwnerRecord()->isArchived())
                    ->mutateDataUsing(function (array $data): array {
                        $data['added_by'] = Auth::id();

                        // Only one of the two is ever kept, so a record
                        // cannot claim to be both.
                        if (($data['source'] ?? null) === ProjectDocument::SOURCE_LINK) {
                            $data['file_path'] = null;
                        } else {
                            $data['url'] = null;
                        }

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (?ProjectDocument $record): ?string => $record?->openUrl())
                    ->openUrlInNewTab(),

                EditAction::make()->visible(fn (ProjectDocument $record): bool => $this->mayAlter($record)),
                DeleteAction::make()->visible(fn (ProjectDocument $record): bool => $this->mayAlter($record)),
            ])
            ->defaultSort('document_date', 'desc');
    }
}
