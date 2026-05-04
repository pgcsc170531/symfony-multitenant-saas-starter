<?php

namespace App\Controller\Tenant;

use App\Entity\Tenant\Invoice;
use App\Entity\Tenant\InvoiceItem;
use App\Entity\Tenant\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/store/sales')]
class StoreSalesController extends AbstractController
{
    #[Route('/walk-in', name: 'app_tenant_store_walkin', methods: ['POST'])]
    public function createWalkInSale(Request $request, EntityManagerInterface $em): Response
    {
        $buyerName = $request->request->get('buyer_name', 'Walk-in Customer');
        $productId = $request->request->get('product_id');
        $quantity = (int) $request->request->get('quantity', 1);

        $product = $em->getRepository(Product::class)->find($productId);

        if (!$product) {
            $this->addFlash('error', 'Product not found.');
            return $this->redirectToRoute('app_tenant_product_index');
        }

        if ($product->getStockQuantity() < $quantity) {
            $this->addFlash('error', "Not enough stock. Only {$product->getStockQuantity()} remaining.");
            return $this->redirectToRoute('app_tenant_product_index');
        }

        // 1. Create Invoice
        $invoice = new Invoice();
        $invoice->setBuyerName($buyerName);
        $invoice->setInvoiceNumber('REC-' . strtoupper(uniqid()));
        $invoice->setStatus('UNPAID');
        $invoice->setType('RETAIL'); 
        $invoice->setPaidAmount("0");

        // 2. Deduct Stock
        $product->setStockQuantity($product->getStockQuantity() - $quantity);
        $em->persist($product);

        // 3. Create Item
        $unitPrice = (float)$product->getUnitPrice();
        $totalPrice = $unitPrice * $quantity;

        $item = new InvoiceItem();
        $item->setInvoice($invoice);
        $item->setProduct($product);
        $item->setQuantity($quantity);
        $item->setAmount((string)$totalPrice);
        $item->setDescription($product->getName()); 
        $em->persist($item);

        $invoice->setTotalAmount((string)$totalPrice);
        $em->persist($invoice);
        $em->flush();

        $this->addFlash('success', 'Sale recorded! Please collect payment.');
        return $this->redirectToRoute('app_tenant_invoice_show', ['id' => $invoice->getId()]);
    }

    #[Route('/api/product/{id}', name: 'app_tenant_api_product_details', methods: ['GET'])]
    public function getProductDetails(int $id, EntityManagerInterface $em): Response
    {
        $product = $em->getRepository(Product::class)->find($id);

        if (!$product) {
            return $this->json(['error' => 'Product not found'], 404);
        }

        return $this->json([
            'id' => $product->getId(),
            'name' => $product->getName(),
            'price' => $product->getUnitPrice(),
            'stock' => $product->getStockQuantity(),
            'category' => $product->getCategory()
        ]);
    }
}