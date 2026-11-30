# Media library

On a Symfony host the bundle keeps its own media library: records in five `cms_media*` tables, files in one directory, variants drawn by LiipImagineBundle, SVG files cleaned by the bundle. No screen manages it yet (lot 6D): your code adds files through the `MediaLibrary` service.

## Configuration

| What | How |
|---|---|
| The directory of the files | Parameter `openstudio_cms.media_directory`, required ([Configuration](configuration.md#container-parameters)). Files are stored there under random names, variants under `variants/{id}/` |
| The drawing of variants | Register `LiipImagineBundle` and choose a driver: `liip_imagine: { driver: gd }` (or `imagick`). No filter set is needed: the bundle builds its filters from the address |
| The routes | `SymfonyRoutes::configure()` |

## Addresses

The addresses are the same on every host, built by [`MediaAddresses`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Media/Library/MediaAddresses.php) and served by [`MediaController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/MediaController.php).

| Route | Path |
|---|---|
| `openstudio_cms_media_image` | `GET`, `HEAD` `/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}` |
| `openstudio_cms_media_video` | `GET`, `HEAD` `/video-library/{id}.mp4` |

An image address follows the IIIF image API ([`VariantRequestReader`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/VariantRequestReader.php)):

| Segment | Values |
|---|---|
| `region` | `full`, `square`, `x,y,w,h` in pixels, `pct:x,y,w,h` |
| `size` | `max`, `pct:n`, `w,`, `,h`, `w,h`, `!w,h` (fit inside), `*w,h` (letterbox on white); a leading `^` allows enlarging |
| `rotation` | `0` to `360`, at most two decimals; `!n` mirrors first |
| `quality` | `default`, `color`, `gray`, `bitonal`; only `gray` changes the pixels |
| `format` | `jpg`, `jpeg`, `png`, `gif`, `webp`; `jp2` with Imagick built for it |

Example: `/image-library/42/full/800,/0/default.webp`.

| Case | Answer |
|---|---|
| A variant drawn or kept | 200, the file, `Cache-Control: max-age=0, must-revalidate, private`, `X-Content-Type-Options: nosniff` |
| An SVG record | Served as stored, `image/svg+xml`, `Content-Security-Policy: sandbox`; any format but `svg` is 400 |
| A request the reader refuses (a size above the region without `^`, a format the driver cannot write) | 400 |
| No record, no file, or an image address for a video (and the reverse) | 404 |

Each image keeps at most 100 variants on disk ([`VariantStore`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/VariantStore.php)); past that, a variant is drawn and sent, not kept. Replacing or deleting an image removes its variants.

## Adding files from your code

The port is `OpenStudio\CmsBundle\Media\Library\MediaLibrary` ([interface](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Media/Library/MediaLibrary.php)), answered on Symfony by [`DbalMediaLibrary`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/DbalMediaLibrary.php). Inject it and call `store()`:

```php
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use Symfony\Component\HttpFoundation\File\File;

$record = $mediaLibrary->store(new File('/path/to/photo.jpg'), 'A photo', 'en_US');
```

The type is read from the content, never from the name: `bmp`, `gif`, `jpeg`, `png`, `webp`, `svg`, `mp4`, `mov` and `webm` are accepted, anything else throws `UnsupportedMediaException` ([`MediaFileType`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/MediaFileType.php)). An image must decode; a video is stored as sent. Other methods replace a file, describe it per language, mark it decorative, delete it, and list or order records.

## Cleaning of an SVG

Every SVG is cleaned before it is stored, by [`DomSvgCleaner`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/Media/DomSvgCleaner.php), written for the bundle under LGPL. It rebuilds the drawing from a list of allowed elements and attributes: scripts, `foreignObject`, event handlers, comments, processing instructions and the DOCTYPE go, and a reference outside the document is reported. It parses with no entity substitution, no DTD and no network, and refuses an oversized document. The allowed lists are the cases of [`SvgCleanerContract`](https://github.com/openstudio-fr/cms-bundle/blob/main/Tests/Contract/Media/SvgCleanerContract.php).

## Not there yet

- The media screen, the picker and the upload form: lot 6D.
- Icons of the library on a screen: lot 6D.

!!! note "To be written"
    Whether video conversion (posters, `cms_video_conversion`) runs on a Symfony host, and what it needs. Not checked against the code yet.
