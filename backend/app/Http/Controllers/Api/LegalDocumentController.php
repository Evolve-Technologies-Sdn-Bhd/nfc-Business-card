<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Legal documents: Terms of Service, Privacy Policy and Refund Policy.
 *
 * Each document has written content (Markdown, edited in Admin →
 * Configuration → Legal Documents) and an optional uploaded PDF. The public
 * page shows the written content; "Download" serves the uploaded PDF when
 * there is one, otherwise a PDF generated from the written content.
 *
 * URL slugs (terms / privacy / refund) map to the stored `type` values.
 */
class LegalDocumentController extends Controller
{
    /** slug => [db type, file base name, display title] */
    public const DOCUMENTS = [
        'terms' => ['terms_of_service', 'terms-of-service', 'Terms of Service'],
        'privacy' => ['privacy_policy', 'privacy-policy', 'Privacy Policy'],
        'refund' => ['refund_policy', 'refund-policy', 'Refund Policy'],
    ];

    private const TYPES = ['terms_of_service', 'privacy_policy', 'refund_policy', 'acceptable_use'];

    /**
     * Content saved by the old PDF-only admin screen. It is not real document
     * text, so it is treated as "no written content".
     */
    private const PLACEHOLDER_PATTERN = '/^PDF document uploaded\. Version:/';

    // ------------------------------------------------------------------
    // Existing JSON endpoints (kept for compatibility)
    // ------------------------------------------------------------------

    /** All legal documents (public). */
    public function index()
    {
        try {
            $documents = LegalDocument::with('updater:id,first_name,last_name')->get();

            return response()->json(['success' => true, 'data' => $documents]);
        } catch (\Throwable $e) {
            Log::error('Failed to load legal documents: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Failed to load documents', 'data' => []], 500);
        }
    }

    /** One document by stored type (public). */
    public function show($type)
    {
        $document = LegalDocument::where('type', $type)->first();

        if (!$document) {
            return response()->json(['success' => false, 'message' => 'Document not found'], 404);
        }

        return response()->json(['success' => true, 'data' => $document]);
    }

    public function getTerms()
    {
        return $this->show('terms_of_service');
    }

    public function getPrivacy()
    {
        return $this->show('privacy_policy');
    }

    /** Create or update a document's content and metadata (admin). */
    public function update(Request $request, $type)
    {
        if (!in_array($type, self::TYPES, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid document type'], 400);
        }

        $validator = Validator::make($request->all(), [
            'content' => 'nullable|string|max:200000',
            'version' => 'nullable|string|max:20',
            'effective_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $content = trim((string) $request->input('content', ''));
        $slug = $this->slugForType($type);

        // A document needs something to show: written content or an uploaded PDF.
        if ($content === '' && !($slug && $this->pdfExists($slug))) {
            return response()->json([
                'success' => false,
                'errors' => ['content' => ['Write the document content or upload a PDF first.']],
            ], 422);
        }

        $document = LegalDocument::updateOrCreate(
            ['type' => $type],
            [
                'content' => $content,
                'version' => (string) ($request->input('version') ?: '1.0'),
                'effective_date' => $request->input('effective_date') ?: now(),
                'updated_by' => $request->user()->id,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Document updated successfully',
            'data' => $document->load('updater:id,first_name,last_name'),
        ]);
    }

    // ------------------------------------------------------------------
    // Public page + view / download
    // ------------------------------------------------------------------

    /**
     * Everything the public legal page needs: title, metadata, the written
     * content as sanitised HTML, and whether an uploaded PDF exists.
     */
    public function page(string $slug)
    {
        [$type, , $title] = self::DOCUMENTS[$slug];
        $document = LegalDocument::where('type', $type)->first();
        $markdown = $this->writtenContent($document);
        $pdf = $this->pdfInfo($slug);

        if ($markdown === '' && !$pdf) {
            return response()->json([
                'success' => false,
                'message' => "{$title} has not been published yet.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'slug' => $slug,
                'title' => $title,
                'version' => $document?->version,
                'effective_date' => $document?->effective_date?->toDateString(),
                'updated_at' => $document?->updated_at?->toIso8601String(),
                'content_html' => $markdown !== '' ? $this->toHtml($markdown) : null,
                'has_written_content' => $markdown !== '',
                'pdf' => $pdf,
                'view_url' => url("/api/legal/pdf/{$slug}/view"),
                'download_url' => url("/api/legal/pdf/{$slug}/download"),
            ],
        ]);
    }

    /** Show the document as a PDF in the browser (public). */
    public function viewPdf(string $slug)
    {
        return $this->pdfResponse($slug, 'inline');
    }

    /** Download the document as a PDF (public). */
    public function downloadPdf(string $slug)
    {
        return $this->pdfResponse($slug, 'attachment');
    }

    /** Uploaded-PDF metadata (public; used by the footer modal). */
    public function getPdfInfo(string $slug)
    {
        $info = $this->pdfInfo($slug);

        if (!$info) {
            return response()->json(['success' => false, 'message' => self::DOCUMENTS[$slug][2] . ' document not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'filename' => $info['original_filename'],
                'size' => $info['size'],
                'last_modified' => date('Y-m-d H:i:s', $info['last_modified']),
                'view_url' => "/api/legal/pdf/{$slug}/view",
            ],
        ]);
    }

    // Old explicit route names kept working.
    public function viewTermsPdf()
    {
        return $this->viewPdf('terms');
    }

    public function viewPrivacyPdf()
    {
        return $this->viewPdf('privacy');
    }

    // ------------------------------------------------------------------
    // Admin: uploaded PDF management
    // ------------------------------------------------------------------

    public function checkPdfStatus(string $slug)
    {
        $info = $this->pdfInfo($slug);

        return response()->json([
            'success' => true,
            'exists' => (bool) $info,
            'file_info' => $info,
        ]);
    }

    public function uploadPdf(Request $request, string $slug)
    {
        $validator = Validator::make($request->all(), [
            'pdf' => 'required|file|mimes:pdf|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        [, $base, $title] = self::DOCUMENTS[$slug];

        try {
            $file = $request->file('pdf');
            $path = $file->storeAs('legal-documents', "{$base}.pdf", 'public');

            Storage::disk('public')->put("legal-documents/{$base}-metadata.json", json_encode([
                'original_filename' => $file->getClientOriginalName(),
                'uploaded_at' => now()->toIso8601String(),
                'size' => $file->getSize(),
            ]));

            return response()->json([
                'success' => true,
                'message' => "{$title} PDF uploaded successfully",
                'path' => Storage::disk('public')->url($path),
                'original_filename' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
            ]);
        } catch (\Exception $e) {
            Log::error('Legal PDF upload failed', ['slug' => $slug, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to upload PDF.'], 500);
        }
    }

    /** Remove the uploaded PDF so downloads fall back to the written content. */
    public function deletePdf(string $slug)
    {
        [, $base, $title] = self::DOCUMENTS[$slug];
        Storage::disk('public')->delete(["legal-documents/{$base}.pdf", "legal-documents/{$base}-metadata.json"]);

        return response()->json(['success' => true, 'message' => "{$title} PDF removed"]);
    }

    /** Admin download of the uploaded PDF (or the generated one). */
    public function adminDownloadPdf(string $slug)
    {
        return $this->pdfResponse($slug, 'attachment');
    }

    public function downloadTerms()
    {
        return $this->adminDownloadPdf('terms');
    }

    public function downloadPrivacy()
    {
        return $this->adminDownloadPdf('privacy');
    }

    public function uploadTermsPdf(Request $request)
    {
        return $this->uploadPdf($request, 'terms');
    }

    public function uploadPrivacyPdf(Request $request)
    {
        return $this->uploadPdf($request, 'privacy');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function slugForType(string $type): ?string
    {
        foreach (self::DOCUMENTS as $slug => [$docType]) {
            if ($docType === $type) {
                return $slug;
            }
        }

        return null;
    }

    private function pdfPath(string $slug): string
    {
        return 'legal-documents/' . self::DOCUMENTS[$slug][1] . '.pdf';
    }

    private function pdfExists(string $slug): bool
    {
        return Storage::disk('public')->exists($this->pdfPath($slug));
    }

    /** Uploaded PDF details, or null when none was uploaded. */
    private function pdfInfo(string $slug): ?array
    {
        $disk = Storage::disk('public');
        $path = $this->pdfPath($slug);

        if (!$disk->exists($path)) {
            return null;
        }

        $info = [
            'original_filename' => basename($path),
            'size' => $disk->size($path),
            'last_modified' => $disk->lastModified($path),
            'url' => $disk->url($path),
        ];

        $metadataPath = 'legal-documents/' . self::DOCUMENTS[$slug][1] . '-metadata.json';
        if ($disk->exists($metadataPath)) {
            $metadata = json_decode((string) $disk->get($metadataPath), true);
            if (!empty($metadata['original_filename'])) {
                $info['original_filename'] = $metadata['original_filename'];
            }
        }

        return $info;
    }

    /** The document's real written content ('' when none). */
    private function writtenContent(?LegalDocument $document): string
    {
        $content = trim((string) ($document?->content ?? ''));

        return preg_match(self::PLACEHOLDER_PATTERN, $content) ? '' : $content;
    }

    /**
     * Content → safe HTML. Admins may write Markdown or paste HTML (the seeded
     * documents are HTML), so raw HTML is allowed through the Markdown pass
     * and then filtered to a small allowlist of tags and attributes.
     */
    private function toHtml(string $content): string
    {
        $trimmed = ltrim($content);

        // HTML (a fragment, or a whole pasted page with <head>/<style>): skip
        // Markdown — its indented lines would turn into code blocks — and keep
        // only the <body>. Anything else is Markdown.
        if ($trimmed !== '' && $trimmed[0] === '<') {
            $html = $content;
            if (preg_match('#<body\b[^>]*>(.*?)(?:</body>|$)#is', $html, $m)) {
                $html = $m[1];
            }
            $html = preg_replace('#<!DOCTYPE[^>]*>|<head\b.*?</head>|<title\b.*?</title>|<style\b.*?</style>|<script\b.*?</script>#is', '', $html);
        } else {
            $html = Str::markdown($content, [
                'html_input' => 'allow',
                'allow_unsafe_links' => false,
            ]);
        }

        return $this->sanitizeHtml($html);
    }

    private const ALLOWED_TAGS = [
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'a', 'blockquote', 'code', 'pre', 'span', 'div',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    /** Keep allowlisted tags only; drop every attribute except a safe href. */
    private function sanitizeHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__root') ?? $dom->documentElement;
        $this->cleanNode($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }

    private function cleanNode(\DOMNode $node): void
    {
        // Iterate over a copy: the list changes as nodes are removed/unwrapped.
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }

            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            // Dangerous containers go entirely, contents and all.
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'head', 'title', 'meta', 'link', 'noscript', 'template'], true)) {
                $node->removeChild($child);
                continue;
            }

            $this->cleanNode($child);

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                // Unknown tag: keep its (already cleaned) children, drop the tag.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
            foreach (iterator_to_array($child->attributes) as $attr) {
                $child->removeAttribute($attr->name);
            }

            if ($tag === 'a') {
                // Links written for another site's paths (/terms, /privacy-policy…)
                // point at our own /legal pages instead.
                if (preg_match('#^/(terms(?:-of-service|-and-conditions|-conditions)?|tnc|privacy(?:-policy)?|refunds?(?:-policy)?)/?$#i', $href, $lm)) {
                    $key = strtolower($lm[1]);
                    $href = str_starts_with($key, 'privacy') ? '/legal/privacy'
                        : (str_starts_with($key, 'refund') ? '/legal/refund' : '/legal/terms');
                }

                if (preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $href)) {
                    $child->setAttribute('href', $href);
                    if (preg_match('#^https?://#i', $href)) {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                }
            }
        }
    }

    /**
     * Uploaded PDF if present, otherwise one generated from the written
     * content. 404 when the document has neither.
     */
    private function pdfResponse(string $slug, string $disposition)
    {
        [$type, , $title] = self::DOCUMENTS[$slug];
        $filename = str_replace(' ', '-', $title) . '.pdf';

        if ($this->pdfExists($slug)) {
            return response()->file(storage_path('app/public/' . $this->pdfPath($slug)), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            ]);
        }

        $document = LegalDocument::where('type', $type)->first();
        $markdown = $this->writtenContent($document);

        if ($markdown === '') {
            return response()->json(['success' => false, 'message' => "{$title} has not been published yet."], 404);
        }

        $pdf = Pdf::loadView('legal.pdf', [
            'title' => $title,
            'companyName' => config('invoice.company.name', config('app.name', 'NFCGo')),
            'version' => $document->version,
            'effectiveDate' => $document->effective_date?->format('j F Y'),
            'html' => $this->toHtml($markdown),
            'sourceUrl' => rtrim((string) config('app.frontend_url', config('app.url')), '/') . "/legal/{$slug}",
        ])->setPaper('a4', 'portrait')
            // Embed only the glyphs used, not the whole font (~800KB → tens of KB).
            ->setOption('isFontSubsettingEnabled', true);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }
}
