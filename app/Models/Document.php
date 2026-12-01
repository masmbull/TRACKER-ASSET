<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'asset_id', 'transfer_id', 'document_type', 'document_number', 'title',
        'template_id', 'payload', 'file_path', 'file_type', 'generated_date',
        'generated_by', 'status', 'signature_image', 'nomor_surat',
    ];

    protected function casts(): array
    {
        return [
            'generated_date' => 'date',
            'payload' => 'array',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(AssetTransfer::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * Create a preview document object for a template.
     *
     * Used by the document-preview component to render a template preview
     * without persisting to the database.
     */
    public static function makePreview(DocumentTemplate $template): object
    {
        return new class($template)
        {
            public $title;

            public $document_number;

            public $document_type;

            public $file_path;

            public $asset;

            public $generated_date;

            public $template_id;

            public function __construct($template)
            {
                $this->title = "Pratinjau Template: {$template->name}";
                $this->document_number = 'PREVIEW-'.$template->document_type.'-001';
                $this->document_type = $template->document_type;
                $this->file_path = route('templates.preview.data', ['template' => $template->id]);
                $this->asset = null;
                $this->generated_date = now();
                $this->template_id = $template->id;
            }
        };
    }
}
