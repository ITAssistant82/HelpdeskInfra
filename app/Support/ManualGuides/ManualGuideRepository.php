<?php

namespace App\Support\ManualGuides;

use App\Models\User;
use Filament\Panel;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

class ManualGuideRepository
{
    private const ADMIN_ROLES = ['super_admin', 'admin', 'superuser', 'administrator'];

    private string $guideRoot;

    private string $imageRoot;

    public function __construct(?string $guideRoot = null, ?string $imageRoot = null)
    {
        $this->guideRoot = $guideRoot ?? resource_path('manual-guides/admin');
        $this->imageRoot = $imageRoot ?? resource_path('manual-guides/images/admin');
    }

    public function allFor(?User $user): array
    {
        if (! $this->canUseGuides($user)) {
            return [];
        }

        $guides = [];

        foreach (glob($this->guideRoot.'/*.md') ?: [] as $file) {
            $guide = $this->findFor($user, pathinfo($file, PATHINFO_FILENAME));

            if ($guide !== null) {
                $guides[] = $guide;
            }
        }

        usort($guides, fn (array $left, array $right): int => [$left['order'], $left['title'], $left['slug']] <=> [$right['order'], $right['title'], $right['slug']]);

        return $guides;
    }

    public function findFor(?User $user, string $slug): ?array
    {
        if (! $this->canUseGuides($user) || ! $this->isValidSlug($slug)) {
            return null;
        }

        $file = $this->fileWithin($this->guideRoot, $this->guideRoot.'/'.$slug.'.md');

        if ($file === null) {
            return null;
        }

        $source = file_get_contents($file);

        if ($source === false) {
            return null;
        }

        [$metadata, $markdown] = $this->parseFrontmatter($this->normalizeEncoding($source));
        $roles = $this->parseRoles($metadata['roles'] ?? '');

        if (! $user->hasAnyRole(self::ADMIN_ROLES)
            && ! in_array('all', $roles, true)
            && ! $user->hasAnyRole($roles)) {
            return null;
        }

        $content = $this->renderContent($markdown, $slug);

        return [
            'slug' => $slug,
            'title' => $this->scalar($metadata['title'] ?? '') ?: Str::headline($slug),
            'description' => $this->scalar($metadata['description'] ?? ''),
            'eyebrow' => $this->scalar($metadata['eyebrow'] ?? '') ?: 'Manual Guide',
            'icon' => $this->icon($metadata['icon'] ?? ''),
            'roles' => $roles,
            'order' => (int) $this->scalar($metadata['order'] ?? '0'),
            'intro_html' => $content['intro_html'],
            'sections' => $content['sections'],
        ];
    }

    public function imagePathFor(?User $user, string $slug, string $filename): ?string
    {
        if (! $this->isValidImageFilename($filename) || $this->findFor($user, $slug) === null) {
            return null;
        }

        $root = realpath($this->imageRoot);

        if ($root === false) {
            return null;
        }

        // The canonical path must remain in this guide, including when symlinks exist.
        $directory = $root.DIRECTORY_SEPARATOR.$slug;
        $file = $this->fileWithin($directory, $directory.DIRECTORY_SEPARATOR.$filename, false);

        if ($file === null) {
            return null;
        }

        $image = @getimagesize($file);

        return $image !== false && in_array($image['mime'] ?? '', ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)
            ? $file
            : null;
    }

    private function canUseGuides(?User $user): bool
    {
        return $user !== null
            && $user->is_active
            && ($user->hasAnyRole(self::ADMIN_ROLES) || $user->canAccessPanel(Panel::make()->id('admin')));
    }

    private function isValidSlug(string $slug): bool
    {
        return preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug) === 1;
    }

    private function isValidImageFilename(string $filename): bool
    {
        return preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:png|jpe?g|gif|webp)\z/iD', $filename) === 1;
    }

    private function fileWithin(string $root, string $candidate, bool $resolveRoot = true): ?string
    {
        $directory = $resolveRoot ? realpath($root) : $root;
        $file = realpath($candidate);

        if ($directory === false || $file === false || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $prefix = rtrim(str_replace('\\', '/', $directory), '/').'/';
        $normalized = str_replace('\\', '/', $file);

        if (PHP_OS_FAMILY === 'Windows') {
            $prefix = strtolower($prefix);
            $normalized = strtolower($normalized);
        }

        return str_starts_with($normalized, $prefix) ? $file : null;
    }

    private function normalizeEncoding(string $source): string
    {
        // Check UTF-32 first because its little-endian BOM starts with the UTF-16 BOM.
        foreach ([
            "\x00\x00\xFE\xFF" => 'UTF-32BE',
            "\xFF\xFE\x00\x00" => 'UTF-32LE',
            "\xFE\xFF" => 'UTF-16BE',
            "\xFF\xFE" => 'UTF-16LE',
        ] as $bom => $encoding) {
            if (str_starts_with($source, $bom)) {
                return mb_convert_encoding(substr($source, strlen($bom)), 'UTF-8', $encoding);
            }
        }

        // Older deployed guides may have been saved with Windows' legacy encoding.
        return mb_check_encoding($source, 'UTF-8')
            ? $source
            : mb_convert_encoding($source, 'UTF-8', 'Windows-1252');
    }

    private function parseFrontmatter(string $source): array
    {
        $source = preg_replace('/\A\xEF\xBB\xBF/', '', $source) ?? $source;
        $source = str_replace(["\r\n", "\r"], "\n", $source);

        if (! preg_match('/\A---\n(.*?)\n---(?:\n|\z)/s', $source, $matches)) {
            return [[], $source];
        }

        // Only scalar fields and inline role lists are supported; no YAML tags or objects.
        $metadata = [];

        foreach (explode("\n", $matches[1]) as $line) {
            if (preg_match('/\A([a-z_]+):[\t ]*(.*?)\s*\z/', $line, $field)) {
                $metadata[$field[1]] = $field[2];
            }
        }

        return [$metadata, substr($source, strlen($matches[0]))];
    }

    private function parseRoles(string $value): array
    {
        if (! preg_match('/\A\[(.*)\]\z/s', trim($value), $matches)) {
            return [];
        }

        $roles = [];

        foreach (explode(',', $matches[1]) as $entry) {
            $role = $this->scalar(trim($entry));

            if ($role === '' || preg_match('/\A[a-zA-Z0-9_-]+\z/D', $role) !== 1) {
                return [];
            }

            $roles[] = $role;
        }

        return array_values(array_unique($roles));
    }

    private function scalar(string $value): string
    {
        $value = trim($value);

        if (str_starts_with($value, '"') && str_ends_with($value, '"')) {
            $decoded = json_decode($value, true);

            return is_string($decoded) ? $decoded : substr($value, 1, -1);
        }

        if (str_starts_with($value, "'") && str_ends_with($value, "'")) {
            return str_replace("''", "'", substr($value, 1, -1));
        }

        return $value;
    }

    private function icon(string $value): string
    {
        $icon = $this->scalar($value);

        return preg_match('/\Aheroicon-[osmc]-[a-z0-9-]+\z/D', $icon) === 1 ? $icon : 'heroicon-o-book-open';
    }

    private function renderContent(string $markdown, string $slug): array
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 32,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $document = (new MarkdownParser($environment))->parse($markdown);
        $renderer = new HtmlRenderer($environment);

        $walker = $document->walker();
        $unsupportedImages = [];

        while ($event = $walker->next()) {
            $node = $event->getNode();

            if (! $event->isEntering() || ! $node instanceof Image) {
                continue;
            }

            if (! $this->isValidImageFilename($node->getUrl())) {
                $unsupportedImages[] = $node;

                continue;
            }

            $node->setUrl(route('manual-guides.image', ['slug' => $slug, 'filename' => $node->getUrl()], false));
            $node->data->set('attributes.loading', 'lazy');
            $node->data->set('attributes.decoding', 'async');
        }

        foreach ($unsupportedImages as $image) {
            $image->replaceWith(new Text($this->plainText($image)));
        }

        $intro = [];
        $sections = [];
        $ids = [];

        foreach ($document->children() as $node) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $title = $this->plainText($node) ?: 'Bagian '.(count($sections) + 1);
                $baseId = Str::slug($title) ?: 'bagian-'.(count($sections) + 1);
                $id = $baseId;
                $occurrence = 1;

                while (isset($ids[$id])) {
                    $id = $baseId.'-'.(++$occurrence);
                }

                $ids[$id] = true;
                $sections[] = [
                    'id' => $id,
                    'title' => $title,
                    'nodes' => [],
                ];
            } elseif ($sections === []) {
                $intro[] = $node;
            } else {
                $sections[array_key_last($sections)]['nodes'][] = $node;
            }
        }

        foreach ($sections as &$section) {
            $section['html'] = $renderer->renderNodes($section['nodes']);
            unset($section['nodes']);
        }
        unset($section);

        return ['intro_html' => $renderer->renderNodes($intro), 'sections' => $sections];
    }

    private function plainText(Node $node): string
    {
        $text = '';
        $walker = $node->walker();

        while ($event = $walker->next()) {
            if ($event->isEntering() && $event->getNode() instanceof StringContainerInterface) {
                $text .= $event->getNode()->getLiteral();
            }
        }

        return trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
    }
}
