# Kode Unik & QRIS

A small WooCommerce plugin for Indonesian stores that accept **bank transfers and QRIS without a payment gateway**. It adds a unique payment code to every order and shows your QRIS on the order confirmation page and in the order email, so customers can pay and you can match payments quickly.

## What it does

- **Unique payment code**: adds a random amount between 1 and 999 to the order total, shown as "Unique payment code" in the cart, checkout, order and emails. Each payment has a different total, so you can tell transfers apart at a glance in your bank statement. The code stays the same while the customer shops, so the total does not jump around.
- **Only for bank transfer**: if the customer chooses another payment method (for example cash on delivery), the code is removed from the order automatically, so they pay a round amount.
- **"Amount to pay" box with QRIS**: on the thank-you page and in the "Order on hold" email, customers see the exact amount to pay, the order number, the payment deadline, and your QRIS image with the merchant name to check. Your bank accounts from WooCommerce are shown right after it.
- Works with WooCommerce's **block-based checkout** and **HPOS** (High-Performance Order Storage).

The plugin uses WooCommerce's built-in **Direct bank transfer** method. It does not connect to any bank or payment service, and it does not confirm payments automatically.

## Requirements

- WordPress 6.0 or newer
- WooCommerce
- PHP 7.4 or newer

## Installation

1. Download this repository as a ZIP (**Code → Download ZIP**).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the ZIP and activate it.
3. Go to **WooCommerce → Settings → Payments** and turn on **Direct bank transfer**, then add your bank accounts there.
4. Go to **WooCommerce → Kode Unik & QRIS** and set:
   - **QRIS image**: choose your QRIS from the Media Library (leave empty if you don't use QRIS).
   - **QRIS merchant name**: the name customers see when they scan, so they know they are paying the right recipient.
   - **Payment deadline**: shown to customers as written, for example "24 hours". Match it with **Hold stock** in WooCommerce → Settings → Products → Inventory.

## Translations

The plugin is written in English and includes an Indonesian translation. It follows the language of each user's WordPress profile.

## Ringkasan (Bahasa Indonesia)

Plugin WooCommerce untuk toko yang menerima transfer bank dan QRIS tanpa payment gateway. Plugin ini menambahkan **kode unik (1–999)** ke setiap pesanan supaya pembayaran mudah dicocokkan, lalu menampilkan **jumlah yang harus dibayar dan gambar QRIS** di halaman terima kasih dan di email pesanan. Kalau pembeli memilih metode lain, seperti COD, kode unik otomatis dihapus. Atur di **WooCommerce → Kode Unik & QRIS**.

## License

GPLv2 or later. See [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html).

## Author

PT ANGPHOT Orion Indonesia
