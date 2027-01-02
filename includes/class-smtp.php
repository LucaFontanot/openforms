<?php
/**
 * The SMTP talk of one message, with an end.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * PHPMailer's time limits hold for one reply, not for the talk, and it cannot say
 * whether a message it reports as failed had already been handed over. This does both.
 * Loaded only inside phpmailer_init, where the parent class is there.
 */
class Smtp extends \PHPMailer\PHPMailer\SMTP {

	/** @var float When the talk has to be over. */
	private $ends = 0.0;

	/** @var int Seconds the reply to the whole message gets, whatever is left. */
	private $after = 0;

	/** @var bool The message was handed over and no clear answer came. */
	private $unsure = false;

	/** @var bool The server said it took the message. */
	private $taken = false;

	/** @var string[] Recipients the server did not accept. */
	private $refused = array();

	/** @var callable|null Called just before the message is handed over. */
	private $handing = null;

	/**
	 * Give a mailer a connection that keeps to the time.
	 *
	 * @param object   $mailer  PHPMailer, or what stands in its place.
	 * @param int      $seconds For the talk up to the message.
	 * @param int      $after   For the reply to the message.
	 * @param callable $handing Called just before the message is handed over.
	 * @return array The bounded connection, or null when the mailer keeps its own, and what puts
	 *               everything back.
	 */
	public static function install( $mailer, $seconds, $after, callable $handing ) {
		$saved = array();
		$limit = static function ( $object, $name, $value ) use ( &$saved ) {
			if ( isset( $object->$name ) ) {
				$saved[]       = array( $object, $name, $object->$name );
				$object->$name = min( $object->$name, $value );
			}
		};
		$smtp  = null;
		$old   = null;
		if ( method_exists( $mailer, 'getSMTPInstance' ) && method_exists( $mailer, 'setSMTPInstance' ) ) {
			$old = $mailer->getSMTPInstance();
			if ( \PHPMailer\PHPMailer\SMTP::class === get_class( $old ) && ! $old->connected() ) {
				$smtp          = new self();
				$smtp->ends    = microtime( true ) + $seconds;
				$smtp->after   = $after;
				$smtp->handing = $handing;
				$mailer->setSMTPInstance( $smtp );
			} else {
				// Another plugin's own class, or a connection already open: only its limits are set.
				$limit( $old, 'Timeout', $seconds );
				$limit( $old, 'Timelimit', $seconds );
				$old = null;
			}
		}
		// Several hosts are tried one after the other; our own connection counts the time itself.
		$hosts = isset( $mailer->Host ) ? count( explode( ';', (string) $mailer->Host ) ) : 1; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$limit( $mailer, 'Timeout', $smtp ? $seconds : (int) ceil( $seconds / max( 1, $hosts ) ) );
		$restore = static function () use ( &$saved, $mailer, $smtp, $old ) {
			foreach ( array_reverse( $saved ) as list( $object, $name, $value ) ) {
				$object->$name = $value;
			}
			if ( $smtp ) {
				$smtp->close();
				$mailer->setSMTPInstance( $old );
			}
		};
		return array( $smtp, $restore );
	}

	/** Whether the server said it took the message. */
	public function taken() {
		return $this->taken;
	}

	/** Recipients the server did not accept. */
	public function refused() {
		return $this->refused;
	}

	/** All the hosts of a list share what is left. */
	public function connect( $host, $port = null, $timeout = 30, $options = array() ) {
		$left = (int) ceil( $this->ends - microtime( true ) );
		return $left > 0 && parent::connect( $host, $port, min( $timeout, $left ), $options );
	}

	public function recipient( $address, $dsn = '' ) {
		$ok = parent::recipient( $address, $dsn );
		if ( ! $ok ) {
			$this->refused[] = (string) $address;
		}
		return $ok;
	}

	/** Whether the message may have arrived although sending it failed. */
	public function unsure() {
		return $this->unsure;
	}

	/** Each reply gets what is left of the whole, not a limit of its own. */
	protected function get_lines() {
		$left            = max( 1, (int) ceil( $this->ends - microtime( true ) ) );
		$this->Timeout   = $left; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->Timelimit = $left; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		return parent::get_lines();
	}

	protected function sendCommand( $command, $commandstring, $expect ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( 'DATA END' !== $command ) {
			return parent::sendCommand( $command, $commandstring, $expect );
		}
		$open = $this->connected();
		if ( $open && $this->handing ) {
			call_user_func( $this->handing );
		}
		$this->ends = max( $this->ends, microtime( true ) + $this->after );
		$ok         = parent::sendCommand( $command, $commandstring, $expect );
		// A refusal in words (4xx, 5xx) is certain; silence or a broken line is not.
		$this->unsure = $open && ! $ok && ! preg_match( '/^[45]\d\d/', (string) $this->getLastReply() );
		$this->taken  = (bool) $ok;
		return $ok;
	}
}
