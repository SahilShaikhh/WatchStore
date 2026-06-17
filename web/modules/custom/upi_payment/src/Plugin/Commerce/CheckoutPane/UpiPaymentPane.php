<?php

namespace Drupal\upi_payment\Plugin\Commerce\CheckoutPane;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\CheckoutPaneBase;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\CheckoutPaneInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Provides the custom payment information pane for UPI.
 *
 * @CommerceCheckoutPane(
 *   id = "upi_payment_information",
 *   label = @Translation("UPI Payment Setup"),
 *   display_label = @Translation("Complete Your UPI Payment"),
 *   default_step = "payment",
 *   wrapper_element = "fieldset",
 * )
 */
class UpiPaymentPane extends CheckoutPaneBase implements CheckoutPaneInterface {

  /**
   * {@inheritdoc}
   */
  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    /** @var \Drupal\commerce_payment\Entity\PaymentGatewayInterface $gateway */
    $gateway = $this->order->get('payment_gateway')->entity;

    // Check if the current payment gateway selected is our UPI plugin OR the generic Manual plugin (used for COD).
    $plugin_id = $gateway->getPluginId();
    if (!$gateway || ($plugin_id !== 'custom_upi' && $plugin_id !== 'manual' && $plugin_id !== 'cash_on_delivery')) {
      // If it's neither UPI nor COD, don't show anything in this custom pane.
      return $pane_form;
    }

    $is_cod = ($plugin_id === 'manual' || $plugin_id === 'cash_on_delivery');

    // To generate the QR code for COD, we need to locate the UPI ID from the custom_upi gateway!
    $upi_id = '';
    $payee_name = '';
    $gateways = \Drupal::entityTypeManager()->getStorage('commerce_payment_gateway')->loadMultiple();
    foreach ($gateways as $g) {
      if ($g->getPluginId() === 'custom_upi') {
         $config_plugin = $g->getPlugin()->getConfiguration();
         $upi_id = $config_plugin['upi_id'] ?? '';
         $payee_name = urlencode($config_plugin['payee_name'] ?? '');
         break;
      }
    }
    
    // Get the total order amount and configuration amounts
    $total = $this->order->getTotalPrice();
    $currency = $total ? $total->getCurrencyCode() : 'INR';
    $upi_config = \Drupal::config('upi_payment.settings');

    if ($is_cod) {
      $amount_val = $upi_config->get('cod_advance_amount') ?: 200;
      $amount = number_format((float) $amount_val, 2, '.', '');
      $instruction_text = '<h3>Advance Payment Required for COD</h3><p>Please pay a ₹' . $amount . ' advance deposit to confirm your Cash on Delivery order. Scanning the code or clicking the buttons will pre-fill the exact security deposit securely.</p><p><strong>Advance to Pay: </strong> ₹' . $amount . '</p>';
    } else {
      $amount = $total ? number_format((float) $total->getNumber(), 2, '.', '') : '0.00';
      $instruction_text = '<h3>Secure UPI Payment</h3><p>Scan the QR code on desktop or click the buttons below on your phone to instantly open your UPI app.</p><p><strong>Amount to Pay: </strong> ₹' . $amount . '</p>';
    }

    // The standardized UPI link format
    // upi://pay?pa=UPIID&pn=NAME&am=AMOUNT&cu=INR
    $upi_link = "upi://pay?pa={$upi_id}&pn={$payee_name}&am={$amount}&cu={$currency}&tn=Order%20{$this->order->getOrderNumber()}";

    // Generate the QR Code image as a base64 Data URI
    $options = new QROptions([
      'version'      => 5,
      'outputType'   => QRCode::OUTPUT_MARKUP_SVG,
      'eccLevel'     => QRCode::ECC_L,
    ]);

    $qrcode = new QRCode($options);
    $qr_svg = $qrcode->render($upi_link);

    $pane_form['instructions'] = [
      '#markup' => $instruction_text,
    ];

    // Desktop view: The QR Code
    $pane_form['qr_code'] = [
      '#type' => 'html_tag',
      '#tag' => 'img',
      '#attributes' => [
        'src' => $qr_svg,
        'alt' => 'UPI QR Code',
        'class' => ['upi-qr-code-img', 'upi-desktop-qr'],
        'style' => 'max-width: 300px; display: block; margin: 20px auto; border: 1px solid #ddd; padding: 15px; border-radius: 8px;',
      ],
    ];

    // Mobile view: Deep Links with CDN logos
    $pane_form['mobile_buttons'] = [
      '#markup' => '
        <div class="upi-mobile-links">
          <a href="' . $upi_link . '" class="upi-app-button upi-btn-gpay">
            <img src="https://upload.wikimedia.org/wikipedia/commons/f/f2/Google_Pay_Logo.svg" class="upi-app-icon" alt="GPay">
            Pay with GPay
          </a>
          <a href="' . $upi_link . '&am=' . $amount . '" class="upi-app-button upi-btn-phonepe">
            <img src="https://w7.pngwing.com/pngs/332/615/png-transparent-phonepe-india-unified-payments-interface-india-purple-violet-text-thumbnail.png" class="upi-app-icon" alt="PhonePe">
            Pay with PhonePe
          </a>
          <a href="' . $upi_link . '" class="upi-app-button upi-btn-paytm">
             <img src="https://w7.pngwing.com/pngs/173/994/png-transparent-paytm-social-icons-color-icon-thumbnail.png" class="upi-app-icon" alt="Paytm">
            Pay with Paytm
          </a>
        </div>
      ',
    ];
    
    // Attach the polling JavaScript library and the responsive CSS we just created.
    $pane_form['#attached']['library'][] = 'upi_payment/polling';
    $pane_form['#attached']['library'][] = 'upi_payment/mobile_styling';

    $pane_form['#attached']['drupalSettings']['upiPayment'] = [
      'orderId' => $this->order->id(),
      'verifyUrl' => Url::fromRoute('upi_payment.verify', ['commerce_order' => $this->order->id()])->toString(),
    ];

    $pane_form['polling_status'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'id' => 'upi-payment-status',
        'class' => ['messages', 'messages--warning'],
      ],
      '#value' => $this->t('Waiting for your payment... Please do not close this window.'),
    ];

    return $pane_form;
  }

  /**
   * {@inheritdoc}
   */
  public function validatePaneForm(array &$pane_form, FormStateInterface $form_state, array &$complete_form) {
    /** @var \Drupal\commerce_payment\Entity\PaymentGatewayInterface $gateway */
    $gateway = $this->order->get('payment_gateway')->entity;
    if (!$gateway || $gateway->getPluginId() !== 'custom_upi') {
      return;
    }

    // IF we are in the review step and we just clicked "Pay and complete",
    // and the order is still "draft" (meaning the IMAP polling hasn't marked it as "placed" yet)
    // We throw a validation error to prevent the form from actually submitting!
    if ($this->order->getState()->value === 'draft') {
      $form_state->setError($pane_form, $this->t('Please wait for your UPI payment to be verified.'));
    }
  }

}
