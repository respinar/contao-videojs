<?php

declare(strict_types=1);

namespace Respinar\ContaoVideojsBundle\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemItemIterator;
use Contao\CoreBundle\Filesystem\FilesystemUtil;
use Contao\CoreBundle\Filesystem\SortMode;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\StringUtil;
use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-type MediaData array{
 *      media: array{
 *          type: 'video'|'audio',
 *          attributes: HtmlAttributes,
 *          sources: list<HtmlAttributes>,
 *          tracks?: list<HtmlAttributes>
 *      },
 *      metadata: Metadata,
 *      player: array{attributes: HtmlAttributes, skin_attributes: HtmlAttributes}|null
 *  }
 */
#[AsContentElement(category: 'media')]
class VideojsController extends AbstractContentElementController
{
    public const TYPE = 'videojs';

    /**
     * @var array<string, UriInterface>
     */
    private array $publicUriByStoragePath = [];

    public function __construct(
        #[Autowire(service: 'contao.filesystem.virtual.files')]
        private readonly VirtualFilesystem $filesStorage,
        private readonly Locales $locales,
    ) {
    }

    /**
     * Builds the inline style for the Video.js skin: aspect ratio (default 16:9)
     * and an optional maximum width.
     */
    private static function buildSkinStyle(int|null $width, int|null $height): string
    {
        $style = 'aspect-ratio: '.($width && $height ? $width.' / '.$height : '16 / 9');

        if ($width) {
            $style .= '; max-width: '.$width.'px';
        }

        return $style;
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $filesystemItems = FilesystemUtil::listContentsFromSerialized($this->filesStorage, $model->playerSRC ?: '');

        if (!$sourceFiles = $this->getSourceFiles($filesystemItems)) {
            return new Response();
        }

        $template->set('source_files', $sourceFiles);

        if ($this->isBackendScope($request)) {
            return $template->getResponse();
        }

        $figureData = $filesystemItems->first()?->isVideo() ?? false
            ? $this->buildVideoMediaData($model, $sourceFiles)
            : $this->buildAudioMediaData($model, $sourceFiles);

        // The Contao figure component expects the media data as "figure".
        $template->set('figure', (object) $figureData);

        if ($schemaData = $this->buildSchemaData($model, $sourceFiles[0])) {
            $template->set('schema', $schemaData);
        }

        return $template->getResponse();
    }

    /**
     * @param list<FilesystemItem> $sourceFiles
     *
     * @return array<string, mixed>
     *
     * @phpstan-return MediaData
     */
    private function buildVideoMediaData(ContentModel $model, array $sourceFiles): array
    {
        $poster = null;

        if ($uuid = $model->posterSRC) {
            $poster = $this->filesStorage->generatePublicUri(Uuid::fromBinary($uuid));
        }

        [$width, $height] = $this->getPlayerDimensions($model);

        $attributes = $this->parsePlayerOptions($model)
            ->setIfExists('id', 'videojs-'.$model->id)
            ->setIfExists('preload', $model->playerPreload)
        ;

        if ($player = $this->buildPlayerData($model, $poster ? (string) $poster : null, $width, $height, true)) {
            // The Video.js skin provides the controls and reads the poster from the player.
            $attributes->set('playsinline');
        } else {
            // Without controls the media element is rendered on its own.
            $attributes
                ->setIfExists('poster', $poster ? (string) $poster : null)
                ->setIfExists('width', $width)
                ->setIfExists('height', $height)
            ;
        }

        $range = $model->playerStart || $model->playerStop
            ? '#t='.$model->playerStart.($model->playerStop ? ','.$model->playerStop : '')
            : '';

        $captions = [$model->playerCaption];
        $localeNames = $this->locales->getLocales(null, true);

        $sources = array_map(
            function (FilesystemItem $item) use (&$captions, $range): HtmlAttributes {
                $captions[] = $item->getExtraMetadata()->getLocalized()?->getDefault()?->getCaption();

                return (new HtmlAttributes())
                    ->setIfExists('type', $item->getMimeType(''))
                    ->set('src', $this->publicUriByStoragePath[$item->getPath()].$range)
                ;
            },
            $sourceFiles,
        );

        $tracks = [];

        if (null !== $model->textTrackSRC) {
            $trackItems = FilesystemUtil::listContentsFromSerialized($this->filesStorage, $model->textTrackSRC);

            foreach ($trackItems as $trackItem) {
                if (!$publicUri = $this->filesStorage->generatePublicUri($trackItem->getPath())) {
                    continue;
                }

                $extraMetadata = $trackItem->getExtraMetadata();

                if (!$textTrack = $extraMetadata->getTextTrack()) {
                    continue;
                }

                if (!$langCode = $textTrack->getSourceLanguage()) {
                    continue;
                }

                if (!$label = $extraMetadata->getLocalized()?->getFirst()?->getTitle()) {
                    $label = $localeNames[$langCode] ?? $langCode;
                }

                $tracks[] = (new HtmlAttributes())
                    ->setIfExists('kind', $textTrack->getType()?->value)
                    ->set('label', $label)
                    ->set('srclang', $langCode)
                    ->set('src', $publicUri)
                ;
            }

            ($tracks[0] ?? null)?->set('default');
        }

        return [
            'media' => [
                'type' => 'video',
                'attributes' => $attributes,
                'sources' => $sources,
                'tracks' => $tracks,
            ],
            'metadata' => new Metadata([
                Metadata::VALUE_CAPTION => array_filter($captions)[0] ?? '',
            ]),
            'player' => $player,
        ];
    }

    /**
     * @param list<FilesystemItem> $sourceFiles
     *
     * @return array<string, mixed>
     *
     * @phpstan-return MediaData
     */
    private function buildAudioMediaData(ContentModel $model, array $sourceFiles): array
    {
        $attributes = $this
            ->parsePlayerOptions($model)
            ->setIfExists('id', 'videojs-'.$model->id)
            ->setIfExists('preload', $model->playerPreload)
        ;

        $player = $this->buildPlayerData($model, null, null, null, false);

        if ($player) {
            $attributes->set('playsinline');
        }

        $captions = [$model->playerCaption];

        $sources = array_map(
            function (FilesystemItem $item) use (&$captions): HtmlAttributes {
                $captions[] = $item->getExtraMetadata()->getLocalized()?->getDefault()?->getCaption();

                return (new HtmlAttributes())
                    ->setIfExists('type', $item->getMimeType(''))
                    ->set('src', (string) $this->publicUriByStoragePath[$item->getPath()])
                ;
            },
            $sourceFiles,
        );

        return [
            'media' => [
                'type' => 'audio',
                'attributes' => $attributes,
                'sources' => $sources,
                'tracks' => [],
            ],
            'metadata' => new Metadata([
                Metadata::VALUE_CAPTION => array_filter($captions)[0] ?? '',
            ]),
            'player' => $player,
        ];
    }

    /**
     * Returns the native media attributes. "controls" is never set on the media
     * element: the Video.js skin renders the controls (and native controls would
     * show up next to them).
     */
    private function parsePlayerOptions(ContentModel $model): HtmlAttributes
    {
        $attributes = new HtmlAttributes();

        foreach (StringUtil::deserialize($model->playerOptions, true) as $option) {
            if ('player_nocontrols' === $option) {
                continue;
            }

            $attributes->set(substr($option, 7));
        }

        return $attributes;
    }

    private function hasControls(ContentModel $model): bool
    {
        return !\in_array('player_nocontrols', StringUtil::deserialize($model->playerOptions, true), true);
    }

    /**
     * Returns the attributes for the Video.js player and skin elements, or null
     * if the controls are disabled (the bare media element is rendered instead).
     *
     * @return array{attributes: HtmlAttributes, skin_attributes: HtmlAttributes}|null
     */
    private function buildPlayerData(ContentModel $model, string|null $poster, int|null $width, int|null $height, bool $isVideo): array|null
    {
        if (!$this->hasControls($model)) {
            return null;
        }

        $skinAttributes = new HtmlAttributes();

        // Audio skins size themselves; only video needs an aspect ratio.
        if ($isVideo) {
            $skinAttributes->set('style', self::buildSkinStyle($width, $height));
        }

        return [
            'attributes' => (new HtmlAttributes())->setIfExists('poster', $poster),
            'skin_attributes' => $skinAttributes,
        ];
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function getPlayerDimensions(ContentModel $model): array
    {
        $size = StringUtil::deserialize($model->playerSize, true);

        $dimension = static fn (mixed $value): int|null => is_numeric($value) && (int) $value > 0 ? (int) $value : null;

        return [$dimension($size[0] ?? null), $dimension($size[1] ?? null)];
    }

    /**
     * @return list<FilesystemItem>
     */
    private function getSourceFiles(FilesystemItemIterator $filesystemItems): array
    {
        $filesystemItems = $filesystemItems->sort(SortMode::mediaTypePriority);
        $items = [];

        foreach ($filesystemItems as $item) {
            if (!$publicUri = $this->filesStorage->generatePublicUri($item->getPath())) {
                continue;
            }

            $items[] = $item;
            $this->publicUriByStoragePath[$item->getPath()] = $publicUri;
        }

        return $items;
    }

    /**
     * Generates schema.org structured data for the media content.
     *
     * @return array<string, mixed>|null
     */
    private function buildSchemaData(ContentModel $model, FilesystemItem $sourceFile): array|null
    {
        $isVideo = $sourceFile->isVideo();
        $schemaType = $isVideo ? 'VideoObject' : 'AudioObject';
        $metadata = $sourceFile->getExtraMetadata();
        $localizedMetadata = $metadata->getLocalized()?->getDefault();

        $schema = [
            '@type' => $schemaType,
            'identifier' => '#/schema/file/'.$sourceFile->getUuid(),
            'name' => !empty($localizedMetadata?->getTitle()) ? $localizedMetadata->getTitle() : pathinfo($sourceFile->getName(), PATHINFO_FILENAME),
            'description' => !empty($localizedMetadata?->getAlt()) ? $localizedMetadata->getAlt() : $localizedMetadata?->getCaption() ?? '',
            'contentUrl' => (string) $this->publicUriByStoragePath[$sourceFile->getPath()],
            'uploadDate' => date('c', $sourceFile->getLastModified()),
        ];

        if ($isVideo) {
            if ($poster = $this->getPosterPath($model)) {
                $schema['thumbnailUrl'] = $poster;
            }

            $size = StringUtil::deserialize($model->playerSize, true);

            if (!empty($size[0]) && !empty($size[1])) {
                $schema['width'] = [
                    '@type' => 'QuantitativeValue',
                    'value' => $size[0],
                    'unitCode' => 'PX',
                ];
                $schema['height'] = [
                    '@type' => 'QuantitativeValue',
                    'value' => $size[1],
                    'unitCode' => 'PX',
                ];
            }
        }

        if (!empty($model->textTrackSRC)) {
            $trackItems = FilesystemUtil::listContentsFromSerialized($this->filesStorage, $model->textTrackSRC);
            $captions = [];

            foreach ($trackItems as $trackItem) {
                if (!$publicUri = $this->filesStorage->generatePublicUri($trackItem->getPath())) {
                    continue;
                }

                $trackMetadata = $trackItem->getExtraMetadata();

                if (!$textTrack = $trackMetadata->getTextTrack()) {
                    continue;
                }

                $captions[] = [
                    '@type' => 'MediaObject',
                    'contentUrl' => (string) $publicUri,
                    'inLanguage' => $textTrack->getSourceLanguage() ?? '',
                ];
            }

            if ($captions) {
                $schema['caption'] = $captions;
            }
        }

        return array_filter($schema);
    }

    private function getPosterPath(ContentModel $model): string|null
    {
        if (!$uuid = $model->posterSRC) {
            return null;
        }

        $uri = $this->filesStorage->generatePublicUri(Uuid::fromBinary($uuid));

        return $uri ? (string) $uri : null;
    }
}
