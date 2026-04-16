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

    // Check if the current payment gateway selected is our UPI plugin.
    if (!$gateway || $gateway->getPluginId() !== 'custom_upi') {
      // If it's not UPI, don't show anything in this custom pane.
      return $pane_form;
    }

    $plugin = $gateway->getPlugin();
    $config = $plugin->getConfiguration();

    $upi_id = $config['upi_id'] ?? '';
    $payee_name = urlencode($config['payee_name'] ?? '');
    
    // Get the total order amount and format it to 2 decimal places.
    $total = $this->order->getTotalPrice();
    $amount = $total ? number_format((float) $total->getNumber(), 2, '.', '') : '0.00';
    $currency = $total ? $total->getCurrencyCode() : 'INR';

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
      '#markup' => '<h3>Scan to Pay via UPI</h3><p>Please scan the QR code below using GPay, PhonePe, or Paytm.</p><p><strong>Amount to Pay: </strong> ₹' . $amount . '</p>',
    ];

    // The QR SVG variable contains a data URI like data:image/svg+xml;base64,...
    $pane_form['qr_code'] = [
      '#type' => 'html_tag',
      '#tag' => 'img',
      '#attributes' => [
        'src' => $qr_svg,
        'alt' => 'UPI QR Code',
        'class' => ['upi-qr-code-img'],
        'style' => 'max-width: 300px; display: block; margin: 20px auto; border: 1px solid #ddd; padding: 15px; border-radius: 8px;',
      ],
    ];
    
    // Attach the polling JavaScript library we will create next.
    $pane_form['#attached']['library'][] = 'upi_payment/polling';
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
