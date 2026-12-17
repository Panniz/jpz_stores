<?php

declare(strict_types=1);

namespace Jpz\Stores\Controller\Admin;

use Configuration;
use Context;
use Jpz\Stores\Form\StorePageType;
use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Install\Installer;
use Jpz\Stores\Presenter\StorePagePresenter;
use Jpz\Stores\Repository\StorePageRepository;
use Jpz\Stores\Routing\PreviewToken;
use Language;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use Store;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tools;
use Validate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Back office delle pagine negozio: elenco dei negozi e modifica della pagina.
 */
class StorePageController extends PrestaShopAdminController
{
    private const CSRF_SETTINGS = 'jpz_stores_settings';

    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", message: 'Access denied.')]
    public function index(StorePageRepository $repository): Response
    {
        $context = Context::getContext();
        $idLang = (int) $context->language->id;
        $presenter = new StorePagePresenter($context);

        $stores = [];
        foreach ($repository->listStores($idLang, (int) $context->shop->id) as $store) {
            $url = $store['has_page'] ? $presenter->getUrl($store['id_store'], $idLang) : null;
            $stores[] = $store + [
                'url' => $url,
                'preview_url' => $url !== null
                    ? $presenter->getUrl($store['id_store'], $idLang, null, [PreviewToken::PARAM => PreviewToken::generate($store['id_store'])])
                    : null,
            ];
        }

        return $this->render('@Modules/jpz_stores/views/templates/admin/index.html.twig', [
            'layoutTitle' => $this->trans('Pagine negozi', [], 'Modules.Jpzstores.Admin'),
            'stores' => $stores,
            'homeBlock' => (bool) Configuration::get(Installer::CONFIG_HOME_BLOCK),
            'storesAdminUrl' => $context->link->getAdminLink('AdminStores'),
            'csrfIntention' => self::CSRF_SETTINGS,
        ]);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", message: 'Access denied.', redirectRoute: 'jpz_stores_index')]
    public function settings(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::CSRF_SETTINGS, (string) $request->request->get('_token'))) {
            $this->addFlash('error', $this->trans('Invalid token', [], 'Admin.Notifications.Error'));

            return $this->redirectToRoute('jpz_stores_index');
        }

        Configuration::updateValue(Installer::CONFIG_HOME_BLOCK, $request->request->getBoolean('home_block') ? 1 : 0);
        $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));

        return $this->redirectToRoute('jpz_stores_index');
    }

    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", message: 'Access denied.', redirectRoute: 'jpz_stores_index')]
    public function edit(int $storeId, Request $request, StorePageRepository $repository, StorePhotoStorage $photos): Response
    {
        $context = Context::getContext();
        $store = new Store($storeId, (int) $context->language->id);
        if (!Validate::isLoadedObject($store)) {
            $this->addFlash('error', $this->trans('The object cannot be loaded (or found).', [], 'Admin.Notifications.Error'));

            return $this->redirectToRoute('jpz_stores_index');
        }

        $languages = Language::getLanguages(false);
        $form = $this->createForm(StorePageType::class, $this->getFormData($storeId, $store, $repository, $languages));
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if (!$this->isGranted('update', Installer::TAB_CLASS_NAME)) {
                $this->addFlash('error', $this->trans('Access denied.', [], 'Admin.Notifications.Error'));

                return $this->redirectToRoute('jpz_stores_edit', ['storeId' => $storeId]);
            }

            if ($form->isValid() && $this->validate($form, $storeId, $repository, $languages)) {
                $errors = $this->save($storeId, $form->getData(), $repository, $photos, $languages);
                if ($errors === []) {
                    $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));
                } else {
                    $this->addFlashErrors($errors);
                }

                return $this->redirectToRoute('jpz_stores_edit', ['storeId' => $storeId]);
            }
        }

        $presenter = new StorePagePresenter($context);
        $idLang = (int) $context->language->id;

        return $this->render('@Modules/jpz_stores/views/templates/admin/edit.html.twig', [
            'layoutTitle' => $this->trans('Pagina del negozio: %name%', ['%name%' => $store->name], 'Modules.Jpzstores.Admin'),
            'form' => $form->createView(),
            'store' => $store,
            'previews' => $this->getPhotoPreviews($storeId, $repository, $photos),
            'previewUrl' => $presenter->getUrl($storeId, $idLang, null, [PreviewToken::PARAM => PreviewToken::generate($storeId)]),
            'storeAdminUrl' => $context->link->getAdminLink('AdminStores', true, [], ['id_store' => $storeId, 'updatestore' => 1]),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $languages
     *
     * @return array<string, mixed>
     */
    private function getFormData(int $storeId, Store $store, StorePageRepository $repository, array $languages): array
    {
        $page = $repository->find($storeId);
        $defaultSlug = (string) Tools::str2url((string) $store->city);

        $data = [
            'active' => $page['active'] ?? false,
            'google_business_url' => $page['google_business_url'] ?? '',
            'manufacturers' => $page['manufacturers'] ?? [],
            'photos' => [],
            'new_photos' => [],
        ];
        foreach (StorePageRepository::LANG_FIELDS as $field) {
            $data[$field] = [];
            foreach ($languages as $language) {
                $idLang = (int) $language['id_lang'];
                $value = (string) ($page['lang'][$idLang][$field] ?? '');
                $data[$field][$idLang] = $field === 'slug' && $value === '' ? $defaultSlug : $value;
            }
        }

        foreach ($repository->findPhotos($storeId) as $photo) {
            $legend = [];
            foreach ($languages as $language) {
                $legend[(int) $language['id_lang']] = $photo['legend'][(int) $language['id_lang']] ?? '';
            }
            $data['photos'][] = [
                'id_photo' => $photo['id_photo'],
                'legend' => $legend,
                'position' => $photo['position'],
                'delete' => false,
            ];
        }

        return $data;
    }

    /**
     * Controlli che il form da solo non sa fare: slug unici per lingua, HTML sicuro.
     *
     * @param list<array<string, mixed>> $languages
     */
    private function validate(FormInterface $form, int $storeId, StorePageRepository $repository, array $languages): bool
    {
        $data = $form->getData();
        $valid = true;
        foreach ($languages as $language) {
            $idLang = (int) $language['id_lang'];
            $slug = (string) ($data['slug'][$idLang] ?? '');
            if ($slug !== '' && $repository->isSlugTaken($slug, $idLang, $storeId)) {
                $form->get('slug')->addError(new FormError(sprintf(
                    'L\'indirizzo "%s" (%s) è già usato da un altro negozio.',
                    $slug,
                    $language['iso_code']
                )));
                $valid = false;
            }

            $content = (string) ($data['content'][$idLang] ?? '');
            if ($content !== '' && !Validate::isCleanHtml($content, (bool) Configuration::get('PS_ALLOW_HTML_IFRAME'))) {
                $form->get('content')->addError(new FormError(sprintf(
                    'Il testo (%s) contiene codice non consentito (script o eventi JavaScript).',
                    $language['iso_code']
                )));
                $valid = false;
            }
        }

        return $valid;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $languages
     *
     * @return list<string> errori da mostrare
     */
    private function save(int $storeId, array $data, StorePageRepository $repository, StorePhotoStorage $photos, array $languages): array
    {
        $lang = [];
        foreach ($languages as $language) {
            $idLang = (int) $language['id_lang'];
            foreach (StorePageRepository::LANG_FIELDS as $field) {
                $lang[$idLang][$field] = trim((string) ($data[$field][$idLang] ?? ''));
            }
        }

        $errors = [];
        $saved = $repository->save($storeId, [
            'active' => (bool) $data['active'],
            'google_business_url' => trim((string) $data['google_business_url']),
            'manufacturers' => array_map('intval', (array) $data['manufacturers']),
        ], $lang);
        if (!$saved) {
            $errors[] = $this->trans('An error occurred while updating an object.', [], 'Admin.Notifications.Error');
        }

        $existing = [];
        foreach ($repository->findPhotos($storeId) as $photo) {
            $existing[$photo['id_photo']] = $photo;
        }

        $maxPosition = 0;
        foreach ((array) $data['photos'] as $photoData) {
            $idPhoto = (int) $photoData['id_photo'];
            if (!isset($existing[$idPhoto])) {
                continue;
            }
            if (!empty($photoData['delete'])) {
                $photos->delete($existing[$idPhoto]['filename']);
                $repository->deletePhoto($idPhoto);
                continue;
            }
            $position = (int) $photoData['position'];
            $maxPosition = max($maxPosition, $position);
            $repository->updatePhoto($idPhoto, $position, array_map(
                static fn ($text): string => trim((string) $text),
                (array) $photoData['legend']
            ));
        }

        foreach ((array) $data['new_photos'] as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }
            try {
                $repository->addPhoto($storeId, $photos->store($file), ++$maxPosition);
            } catch (\RuntimeException $exception) {
                $errors[] = sprintf('%s: %s', $file->getClientOriginalName(), $exception->getMessage());
            }
        }

        return $errors;
    }

    /**
     * Anteprime delle foto per id_photo.
     *
     * @return array<int, string>
     */
    private function getPhotoPreviews(int $storeId, StorePageRepository $repository, StorePhotoStorage $photos): array
    {
        $link = Context::getContext()->link;
        $previews = [];
        foreach ($repository->findPhotos($storeId) as $photo) {
            if ($photos->exists($photo['filename'])) {
                $previews[$photo['id_photo']] = $link->getMediaLink(
                    $photos->getRelativePath($photo['filename'], StorePhotoStorage::WIDTH_SMALL, 'jpg')
                );
            }
        }

        return $previews;
    }
}
