<?php

namespace App\Controller\Tenant;

use App\Entity\Tenant\StoreSetting;
use App\Form\StoreSettingType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

#[Route('/settings')]
class SettingsController extends AbstractController
{
    #[Route('/general', name: 'app_tenant_settings_general')]
    public function general(Request $request, EntityManagerInterface $em, SluggerInterface $slugger): Response 
    {
        // Fetch the single store settings row
        $store = $em->getRepository(StoreSetting::class)->findOneBy([]);
        
        if (!$store) {
            $store = new StoreSetting();
            $em->persist($store);
        }

        $form = $this->createForm(StoreSettingType::class, $store);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logoFile = $form->get('logoFile')->getData();

            if ($logoFile) {
                $originalFilename = pathinfo($logoFile->getClientOriginalName(), PATHINFO_FILENAME);
                $newFilename = $slugger->slug($originalFilename).'-'.uniqid().'.'.$logoFile->guessExtension();

                try {
                    $logoFile->move($this->getParameter('store_logos_directory'), $newFilename);
                    $store->setLogoFilename($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Could not upload logo: '.$e->getMessage());
                }
            }

            $em->flush();
            $this->addFlash('success', 'Store settings updated successfully!');
            return $this->redirectToRoute('app_tenant_settings_general');
        }

        return $this->render('tenant/settings/general.html.twig', [
            'form' => $form->createView(),
            'store' => $store,
        ]);
    }
}