<?php

namespace Drupal\order\EventSubscriber;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\state_machine\Event\WorkflowTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends an email when an order is completely placed.
 */
class OrderCompleteSubscriber implements EventSubscriberInterface {

  /**
   * The mail manager.
   *
   * @var \Drupal\Core\Mail\MailManagerInterface
   */
  protected $mailManager;

  /**
   * The logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs a new OrderCompleteSubscriber object.
   *
   * @param \Drupal\Core\Mail\MailManagerInterface $mail_manager
   *   The mail manager.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(MailManagerInterface $mail_manager, LoggerChannelFactoryInterface $logger_factory) {
    $this->mailManager = $mail_manager;
    $this->logger = $logger_factory->get('order_mail');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    // The commerce_order.place.post_transition event is fired after an order
    // transitions to the "placed" state (or similar completed state).
    $events['commerce_order.place.post_transition'] = ['onOrderPlace'];
    return $events;
  }

  /**
   * Sends an email on order placement.
   *
   * @param \Drupal\state_machine\Event\WorkflowTransitionEvent $event
   *   The workflow transition event.
   */
  public function onOrderPlace(WorkflowTransitionEvent $event) {
    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = $event->getEntity();

    $to = $order->getEmail();
    if (!$to) {
      $this->logger->warning('Order @order_id placed, but no email address is associated with it.', ['@order_id' => $order->id()]);
      return;
    }

    $module = 'order';
    $key = 'order_receipt';
    
    // Send email using site's default langcode.
    $langcode = \Drupal::languageManager()->getDefaultLanguage()->getId();

    $params['order'] = $order;
    $reply = NULL;
    $send = TRUE;

    $this->logger->info('Attempting to send order confirmation email for order @order_id to @email', [
      '@order_id' => $order->id(),
      '@email' => $to,
    ]);

    $result = $this->mailManager->mail($module, $key, $to, $langcode, $params, $reply, $send);

    if ($result['result'] !== TRUE) {
      $this->logger->error('There was a problem sending the order confirmation email for order @order_id to @email', [
        '@order_id' => $order->id(),
        '@email' => $to,
      ]);
    } else {
      $this->logger->notice('Successfully sent order confirmation email for order @order_id to @email', [
        '@order_id' => $order->id(),
        '@email' => $to,
      ]);
    }
  }

}
