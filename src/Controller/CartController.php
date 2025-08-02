<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Annotation\Route;

class CartController extends AbstractController
{
    #[Route('/cart', name: 'app_cart')]
    public function index(SessionInterface $session, ProduitRepository $produitRepository): Response
    {
        $cart = $session->get('cart', []);

        $cartWithData = [];
        $total = 0;

        foreach ($cart as $id => $quantity) {
            $produit = $produitRepository->find($id);
            if ($produit) {
                $cartWithData[] = [
                    'produit' => $produit,
                    'quantity' => $quantity,
                ];
                $total += $produit->getPrix() * $quantity;
            }
        }

        return $this->render('cart/index.html.twig', [
            'items' => $cartWithData,
            'total' => $total,
        ]);
    }

    #[Route('/cart/add/{id}', name: 'cart_add')]
    public function add(Produit $produit, SessionInterface $session): Response
    {
        $cart = $session->get('cart', []);
        $id = $produit->getId();

        if (!isset($cart[$id])) {
            $cart[$id] = 1;
        } else {
            $cart[$id]++;
        }

        $session->set('cart', $cart);

        return $this->redirectToRoute('app_cart');
    }

    #[Route('/cart/remove/{id}', name: 'cart_remove')]
    public function remove(Produit $produit, SessionInterface $session): Response
    {
        $cart = $session->get('cart', []);
        $id = $produit->getId();

        if (isset($cart[$id])) {
            unset($cart[$id]);
        }

        $session->set('cart', $cart);

        return $this->redirectToRoute('app_cart');
    }

    #[Route('/cart/checkout', name: 'app_cart_checkout', methods: ['POST'])]
    public function checkout(SessionInterface $session, ProduitRepository $produitRepository, EntityManagerInterface $entityManager): RedirectResponse
    {
        $cart = $session->get('cart', []);

        if (empty($cart)) {
            $this->addFlash('warning', 'Votre panier est vide.');
            return $this->redirectToRoute('app_cart');
        }

        // Vérifier que le stock est suffisant pour chaque produit
        foreach ($cart as $id => $quantity) {
            $produit = $produitRepository->find($id);
            if (!$produit) {
                $this->addFlash('error', 'Produit introuvable.');
                return $this->redirectToRoute('app_cart');
            }
            if ($produit->getStock() < $quantity) {
                $this->addFlash('error', sprintf('Stock insuffisant pour %s.', $produit->getNom()));
                return $this->redirectToRoute('app_cart');
            }
        }

        // Déduire le stock pour chaque produit
        foreach ($cart as $id => $quantity) {
            $produit = $produitRepository->find($id);
            $produit->setStock($produit->getStock() - $quantity);
            $entityManager->persist($produit);
        }

        $entityManager->flush();

        // Vider le panier
        $session->remove('cart');

        $this->addFlash('success', 'Achat effectué avec succès ! Merci pour votre commande.');

        return $this->redirectToRoute('app_produit_index');
    }
}
