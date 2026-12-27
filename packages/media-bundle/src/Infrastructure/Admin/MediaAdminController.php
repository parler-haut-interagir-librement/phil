<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaInUse;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaAdmin;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Twig\Environment;

/**
 * The file explorer: the media of a collection as a grid or a list, a page at a time; collections created; files
 * uploaded, several at once; a medium renamed, moved to another collection, or deleted; the files a PDF document carries
 * inside it, listed before it is published. The same listing, without the layout, is the picker a form field opens in a
 * dialog.
 *
 * Every form works without JavaScript, then answers with a `303` back to the listing and what was done; the Stimulus
 * controllers send them in the background, asking for JSON. Each listing and change is refused to a user the
 * application's security does not grant the configured attribute, and a form posted from another site is refused
 * ({@see ExplorerAccess}). The application puts the routes behind its firewall too.
 *
 * The pages answer on the bundle's routes, which the application imports, and, when EasyAdminBundle is registered, on
 * the routes `#[AdminRoute]` grafts on each dashboard: there they render in `MediaAdmin::LAYOUT`, and their links and
 * the `303` that follows a change go to the routes of the same dashboard.
 */
#[AdminRoute(path: '/media', name: 'media')]
final readonly class MediaAdminController
{
    /** The routes of `config/admin_routes.php`. */
    public const string INDEX_ROUTE = 'phil_media_admin';

    public const string UPLOAD_ROUTE = 'phil_media_admin_upload';

    public const string COLLECTION_ROUTE = 'phil_media_admin_collection';

    public const string RENAME_ROUTE = 'phil_media_admin_rename';

    public const string MOVE_ROUTE = 'phil_media_admin_move';

    public const string ATTACHMENTS_ROUTE = 'phil_media_admin_attachments';

    public const string DELETE_ROUTE = 'phil_media_admin_delete';

    /** The identifier of a medium, as a route requirement. */
    public const string ID = '[0-9a-f-]{36}';

    public const array VIEWS = ['grid', 'list'];

    /**
     * What a listing reports after a change, by the `done` of its URL.
     */
    public const array OUTCOMES = ['uploaded', 'renamed', 'moved', 'deleted', 'created'];

    /**
     * @param int<1, max> $pageSize
     * @param int<1, max> $maxUploadBytes
     */
    public function __construct(
        private MediaRepository $media,
        private MediaLibrary $library,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private ExplorerAccess $access,
        private string $layout,
        private int $pageSize,
        private int $maxUploadBytes,
    ) {
    }

    #[AdminRoute(path: '/', name: 'index', options: ['methods' => ['GET']])]
    public function index(Request $request, #[MapQueryString(serializationContext: [AbstractNormalizer::SKIP_INVALID_ATTRIBUTES => true])] PageQuery $query): Response
    {
        $collection = $this->collection($this->listedCollection($request));
        $this->access->assertGranted($collection);
        $page = $query->page;
        $view = $request->query->getString('view');
        $done = $request->query->getString('done');
        $media = $this->media->inCollection($collection, $this->pageSize + 1, ($page - 1) * $this->pageSize);
        $picker = $request->query->getBoolean('picker');

        return new Response($this->twig->render($picker ? '@PhilMedia/admin/picker.html.twig' : '@PhilMedia/admin/index.html.twig', [
            'layout' => $this->layout($request),
            'routes' => MediaAdmin::routes($request),
            // A collection closed to the user is not named, in the menu or as a destination.
            'collections' => array_filter($this->media->collections(), $this->access->isGranted(...)),
            'outside_granted' => !$collection instanceof MediaCollection || $this->access->isGranted(null),
            'collection' => $collection,
            'media' => \array_slice($media, 0, $this->pageSize),
            'page' => $page,
            'more' => \count($media) === $this->pageSize + 1,
            'view' => \in_array($view, self::VIEWS, true) ? $view : 'grid',
            'done' => \in_array($done, self::OUTCOMES, true) ? $done : null,
            'error' => $request->query->getString('error'),
            'max_upload_bytes' => $this->maxUploadBytes,
            'csrf_cookie' => $this->access->cookieName(),
        ]));
    }

    #[AdminRoute(path: '/upload', name: 'upload', options: ['methods' => ['POST']])]
    public function upload(Request $request): Response
    {
        $this->access->assertSentFromHere($request);
        $collection = $this->collection($request->request->getString('collection'));
        $this->access->assertGranted($collection);
        $uploaded = [];
        $errors = [];

        foreach ($request->files->all('files') as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $name = $file->getClientOriginalName();

            if (!$file->isValid() || $file->getSize() > $this->maxUploadBytes) {
                $errors[] = ['filename' => $name, 'message' => \sprintf('The file is larger than %d bytes, or did not arrive whole.', $this->maxUploadBytes)];

                continue;
            }

            try {
                $media = $this->library->upload($file->getPathname(), $name, $collection);
                $uploaded[] = ['id' => $media->id, 'filename' => $media->file()->filename];
            } catch (InvalidMedia $invalidMedia) {
                $errors[] = ['filename' => $name, 'message' => $invalidMedia->getMessage()];
            }
        }

        if ([] === $uploaded && [] === $errors) {
            $errors[] = ['filename' => '', 'message' => 'No file was sent.'];
        }

        return $this->answer($request, $collection, 'uploaded', ['uploaded' => $uploaded, 'errors' => $errors], [] === $errors ? null : implode(' ', array_column($errors, 'message')));
    }

    #[AdminRoute(path: '/collections', name: 'collection', options: ['methods' => ['POST']])]
    public function createCollection(Request $request): Response
    {
        $this->access->assertSentFromHere($request);
        $this->access->assertGranted(null);

        try {
            $collection = MediaCollection::create($request->request->getString('key'), $request->request->getString('name'));
        } catch (InvalidMedia $invalidMedia) {
            return $this->answer($request, null, 'created', [], $invalidMedia->getMessage());
        }

        if ($this->media->collection($collection->key) instanceof MediaCollection) {
            return $this->answer($request, null, 'created', [], \sprintf('The collection "%s" exists already.', $collection->key));
        }

        $this->media->save($collection);

        return $this->answer($request, $collection, 'created', ['key' => $collection->key]);
    }

    #[AdminRoute(path: '/{id}/rename', name: 'rename', options: ['requirements' => ['id' => self::ID], 'methods' => ['POST']])]
    public function rename(Request $request, string $id): Response
    {
        $this->access->assertSentFromHere($request);
        $media = $this->found($id);
        $this->access->assertGranted($media);

        try {
            $media->rename($request->request->getString('filename'));
            $this->media->save($media);
        } catch (InvalidMedia $invalidMedia) {
            return $this->answer($request, $media->collection(), 'renamed', [], $invalidMedia->getMessage());
        }

        return $this->answer($request, $media->collection(), 'renamed', ['id' => $media->id, 'filename' => $media->file()->filename]);
    }

    #[AdminRoute(path: '/{id}/move', name: 'move', options: ['requirements' => ['id' => self::ID], 'methods' => ['POST']])]
    public function move(Request $request, string $id): Response
    {
        $this->access->assertSentFromHere($request);
        $media = $this->found($id);
        $this->access->assertGranted($media);
        $from = $media->collection();
        $key = $request->request->getString('collection');
        $to = $this->collection($key);

        if ('' !== $key && !$to instanceof MediaCollection) {
            return $this->answer($request, $from, 'moved', [], \sprintf('There is no collection "%s".', $key));
        }

        // The destination is asked too, the root (`null`) as an upload asks it: a medium goes nowhere closed to the user.
        $this->access->assertGranted($to);
        $media->moveTo($to);
        $this->media->save($media);

        return $this->answer($request, $from, 'moved', ['id' => $media->id, 'collection' => $to?->key]);
    }

    /**
     * The files a PDF document carries inside it, duplicates of a name marked: as a page, or as JSON. A medium that is not
     * a PDF document is a `404`.
     */
    #[AdminRoute(path: '/{id}/attachments', name: 'attachments', options: ['requirements' => ['id' => self::ID], 'methods' => ['GET']])]
    public function attachments(Request $request, string $id): Response
    {
        $media = $this->found($id);
        $this->access->assertGranted($media);
        $attachments = $this->library->pdfAttachments($media) ?? throw new NotFoundHttpException(\sprintf('%s is not a PDF document.', $id));

        if (\in_array('application/json', $request->getAcceptableContentTypes(), true)) {
            return new JsonResponse([
                'complete' => $attachments->complete,
                'files' => $attachments->files,
            ], headers: ['Vary' => 'Accept']);
        }

        return new Response($this->twig->render('@PhilMedia/admin/attachments.html.twig', [
            'layout' => $this->layout($request),
            'routes' => MediaAdmin::routes($request),
            'medium' => $media,
            'attachments' => $attachments,
        ]), headers: ['Vary' => 'Accept']);
    }

    #[AdminRoute(path: '/{id}/delete', name: 'delete', options: ['requirements' => ['id' => self::ID], 'methods' => ['POST']])]
    public function delete(Request $request, string $id): Response
    {
        $this->access->assertSentFromHere($request);
        $media = $this->found($id);
        $this->access->assertGranted($media);
        $collection = $media->collection();

        try {
            $this->library->delete($media);
        } catch (MediaInUse $mediaInUse) {
            return $this->answer($request, $collection, 'deleted', ['places' => $mediaInUse->places], $mediaInUse->getMessage());
        }

        return $this->answer($request, $collection, 'deleted', ['id' => $id]);
    }

    /**
     * JSON for the Stimulus controllers, `422` on a refusal; otherwise a `303` back to the listing.
     *
     * @param array<string, mixed> $data
     */
    private function answer(Request $request, ?MediaCollection $collection, string $done, array $data, ?string $error = null): Response
    {
        if (\in_array('application/json', $request->getAcceptableContentTypes(), true)) {
            return new JsonResponse([...$data, 'error' => $error], null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, ['Vary' => 'Accept']);
        }

        $query = [
            'collection' => $collection?->key,
            'view' => \in_array($request->request->getString('view'), self::VIEWS, true) ? $request->request->getString('view') : null,
            'done' => null === $error ? $done : null,
            'error' => $error,
        ];

        return new RedirectResponse($this->urls->generate(MediaAdmin::routes($request)['index'], $query), Response::HTTP_SEE_OTHER, ['Vary' => 'Accept']);
    }

    private function layout(Request $request): string
    {
        return null === MediaAdmin::dashboardRoute($request) ? $this->layout : MediaAdmin::LAYOUT;
    }

    /**
     * The key of the collection a listing opens on: the `collection` of the query string or, from a
     * `MenuItem::linkToRoute()` of an EasyAdmin dashboard, as `MediaAdmin::menuItem()` gave before 0.6, the one of its
     * `routeParams`, which EasyAdmin does not hand to the controller of a route that has no such placeholder.
     */
    private function listedCollection(Request $request): string
    {
        $key = $request->query->getString('collection');

        if ('' !== $key) {
            return $key;
        }

        $fromMenu = $request->query->all('routeParams')['collection'] ?? '';

        return \is_string($fromMenu) ? $fromMenu : '';
    }

    private function collection(string $key): ?MediaCollection
    {
        return '' === $key ? null : $this->media->collection($key);
    }

    private function found(string $id): Media
    {
        return $this->media->get($id) ?? throw new NotFoundHttpException(\sprintf('There is no medium %s.', $id));
    }
}
