<?php

namespace Drupal\upi_payment\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\commerce_order\Entity\OrderInterface;
use Webklex\PHPIMAP\ClientManager;

/**
 * Controller for UPI Verification via IMAP.
 */
class UpiVerifyController extends ControllerBase {

  /**
   * Verifies an order's payment via IMAP.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $commerce_order
   *   The commerce order being paid for.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response indicating success or failure.
   */
  public function verify(OrderInterface $commerce_order) {
    // Only check if order is still in draft state (unpaid).
    if ($commerce_order->getState()->value !== 'draft') {
       return new JsonResponse(['status' => 'success']);
    }

    $total = $commerce_order->getTotalPrice();
    if (!$total) {
      return new JsonResponse(['status' => 'error', 'message' => 'No order total.']);
    }

    // Load custom UPI settings
    $upi_config = $this->config('upi_payment.settings');
    $bank_email = $upi_config->get('bank_email') ?: 'alerts@hdfcbank.bank.in';
    $payment_keyword = $upi_config->get('payment_keyword') ?: 'Rs.';

    $gateway = $commerce_order->get('payment_gateway')->entity;
    if ($gateway && ($gateway->getPluginId() === 'manual' || $gateway->getPluginId() === 'cash_on_delivery')) {
      // For Cash on Delivery, we only verify the advance deposit amount!
      $expected_amount_float = (float) ($upi_config->get('cod_advance_amount') ?: 200);
    } else {
      $expected_amount_float = (float) $total->getNumber();
    }
    
    // Drupal Commerce often returns 6 decimal places (e.g. 1.000000). 
    // Bank emails usually use 2 decimals (1.00) or 0 decimals (1)
    $expected_amount_2dec = number_format($expected_amount_float, 2, '.', '');
    $expected_amount_0dec = number_format($expected_amount_float, 0, '.', '');

    // Get the billing profile given name to fuzzy match against the email person_name.
    $billing_profile = $commerce_order->getBillingProfile();
    $expected_name = '';
    if ($billing_profile && $billing_profile->hasField('address') && !$billing_profile->get('address')->isEmpty()) {
       $expected_name = strtolower($billing_profile->get('address')->given_name . ' ' . $billing_profile->get('address')->family_name);
       $expected_name = trim($expected_name);
    }

    // Connect to IMAP. 
    $smtp_config = $this->config('smtp.settings');
    $username = trim($smtp_config->get('smtp_username') ?? '');
    $password = trim($smtp_config->get('smtp_password') ?? '');

    if (empty($username) || empty($password)) {
      \Drupal::logger('upi_payment')->error('IMAP Error: Credentials are empty.');
      return new JsonResponse(['status' => 'error', 'message' => 'SMTP/IMAP credentials not configured. Please add them at /admin/config/system/smtp.']);
    }

    try {
      $hostname = '{imap.gmail.com:993/imap/ssl}INBOX';
      \Drupal::logger('upi_payment')->notice('IMAP Step 1: Connecting via native imap_open as @user', ['@user' => $username]);
      
      $inbox = @imap_open($hostname, $username, $password);
      if (!$inbox) {
         throw new \Exception(imap_last_error());
      }
      \Drupal::logger('upi_payment')->notice('IMAP Step 2: Connected successfully. Searching INBOX.');

      // Search for emails dynamically from config.
      $emails = imap_search($inbox, 'FROM "' . $bank_email . '" UNSEEN');
      if (!$emails) {
         // Fallback to all if testing
         $emails = imap_search($inbox, 'FROM "' . $bank_email . '"');
      }
      
      $payment_found = FALSE;

      if ($emails) {
        // Reverse array to check newest emails first
        rsort($emails);
        // Let's get the absolute last email per user's debugging request, or up to 5
        // We will fetch up to 5 but since we reverse sorted, the very first loop is the absolute last email
        $emails = array_slice($emails, 0, 5);
        \Drupal::logger('upi_payment')->notice('IMAP Step 3: Found & sorting recent matching emails.', ['@count' => count($emails)]);

        foreach ($emails as $email_number) {
          // Part 1 is usually plain text, Part 2 is usually HTML
          $body = imap_fetchbody($inbox, $email_number, 1);
          if (empty(trim($body))) {
              $body = imap_fetchbody($inbox, $email_number, 2);
          }
          
          // Emails are often Quoted-Printable encoded
          $body = quoted_printable_decode($body);
          $body = strip_tags($body);
          
          // Get Subject and Arrival Date
          $overview = imap_fetch_overview($inbox, $email_number, 0);
          $subject = $overview[0]->subject ?? 'No Subject';
          
          // Chronological Security Check:
          // The email must have arrived AFTER the order was created, otherwise it's an old payment!
          $email_timestamp = isset($overview[0]->udate) ? $overview[0]->udate : strtotime($overview[0]->date ?? 'now');
          $order_created_timestamp = $commerce_order->getCreatedTime();
          
          // Log the absolute last email for the user to debug on the screen
          \Drupal::logger('upi_payment')->notice('Native Fetched Email: @subject | Arrived: @time | Order Created: @otime | Body: @body', [
            '@subject' => $subject,
            '@time' => date('Y-m-d H:i:s', $email_timestamp),
            '@otime' => date('Y-m-d H:i:s', $order_created_timestamp),
            '@body' => substr($body, 0, 500)
          ]);

          if ($email_timestamp < $order_created_timestamp) {
             \Drupal::logger('upi_payment')->warning('Security Reject: Found match, but the email arrived BEFORE this order was created! Skipping old email.');
             continue;
          }

          // Clean up formatting
          $body_clean = preg_replace('/\s+/', ' ', $body); // Remove excess whitespace
          // Normalize the dynamic keyword space (e.g. 'Rs. ' -> 'Rs.')
          $keyword_variants = [$payment_keyword . ' ', strtoupper($payment_keyword) . ' ', strtolower($payment_keyword) . ' '];
          $body_clean = str_replace($keyword_variants, $payment_keyword, $body_clean); 

          // Try to dynamically extract any number immediately following the payment keyword for debugging
          $found_amount = 'Not Found';
          if (preg_match("/" . preg_quote($payment_keyword, '/') . "([0-9]+\.?[0-9]*)/i", $body_clean, $matches)) {
             $found_amount = $matches[1];
          }

          // Log the extracted amount for the user
          \Drupal::logger('upi_payment')->notice('Verification Debug | Found Amount in Email: @found | Expected Order Amount (2dec): @expected | Expected Order Amount (0dec): @expected_0', [
            '@found' => $found_amount,
            '@expected' => $expected_amount_2dec,
            '@expected_0' => $expected_amount_0dec
          ]);

          // Target dynamic formats using formatted amounts
          if (strpos($body_clean, "{$payment_keyword}{$expected_amount_2dec}") !== FALSE || 
              strpos($body_clean, "{$payment_keyword}{$expected_amount_0dec}") !== FALSE ||
              strpos($body_clean, "{$payment_keyword}{$found_amount}") !== FALSE && (float)$found_amount === $expected_amount_float) {
            
            // Pattern matching to extract the name if needed, or simply string match it.
            if (!empty($expected_name)) {
              $name_parts = explode(' ', $expected_name);
              $name_match = false;
              foreach ($name_parts as $part) {
                // Ignore short parts less than 3 chars for fuzzy matching
                if (strlen($part) >= 3 && stripos($body_clean, $part) !== FALSE) {
                   $name_match = true;
                   break; 
                }
              }
              
              // if (!$name_match) {
              //    \Drupal::logger('upi_payment')->warning('Amount matched, but name did not match expected: @name', ['@name' => $expected_name]);
              //    continue; 
              // }
            }

            // Payment successfully verified!
            $payment_found = TRUE;
            \Drupal::logger('upi_payment')->notice('Payment Verified Successfully for Order #@id', ['@id' => $commerce_order->id()]);
            
            // Mark the email as read using native IMAP
            imap_setflag_full($inbox, $email_number, "\\Seen");
            break;
          }
        }
      }

      imap_close($inbox);

      if ($payment_found) {
        // We must load a perfectly fresh copy of the order right before saving!
        // The AJAX IMAP connection takes a few seconds, meaning the original $commerce_order 
        // entity might be "stale" if the user clicked any buttons, throwing an OrderVersionMismatchException!
        $order_storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
        $fresh_order = $order_storage->load($commerce_order->id());

        // Only transition if it's still safely in draft mode to prevent double-saves
        if ($fresh_order->getState()->value === 'draft') {
          $transition = $fresh_order->getState()->getTransitions();
          if (isset($transition['place'])) {
            $fresh_order->getState()->applyTransition($transition['place']);
            $fresh_order->save();
          }
        }

        return new JsonResponse(['status' => 'success']);
      }

    } catch (\Throwable $e) {
      \Drupal::logger('upi_payment')->error('Native IMAP Error: ' . $e->getMessage() . ' at line ' . $e->getLine());
      return new JsonResponse(['status' => 'error', 'message' => 'IMAP connection failed.']);
    }

    return new JsonResponse(['status' => 'pending']);
  }

}
