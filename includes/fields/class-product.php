<?php
/**
 * Something with a price.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Money;

defined( 'ABSPATH' ) || exit;

/**
 * A card with name, picture and price. The answer is how many; calculations and payments know
 * the price from the document, never from the browser.
 */
class Product extends Quantity {

	/** Type key. */
	public function type(): string {
		return 'product';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Product', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'product';
	}

	/** Extra settings. */
	public function settings(): array {
		$settings = array(
			array( 'key' => 'price', 'type' => 'text', 'label' => __( 'Price', 'liberonda-forms' ), 'help' => __( 'With a point for the cents, like 19.90.', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'currency', 'type' => 'select', 'label' => __( 'Currency', 'liberonda-forms' ), 'choices' => Money::currencies(), 'default' => 'EUR', 'group' => 'content' ),
			array( 'key' => 'image', 'type' => 'image', 'label' => __( 'Picture', 'liberonda-forms' ), 'default' => 0, 'group' => 'content' ),
			array(
				'key'     => 'sold',
				'type'    => 'select',
				'label'   => __( 'How it is chosen', 'liberonda-forms' ),
				'choices' => array(
					'many' => __( 'With a quantity', 'liberonda-forms' ),
					'once' => __( 'One at most, with a tick', 'liberonda-forms' ),
				),
				'default' => 'many',
				'group'   => 'content',
			),
		);
		$settings[] = array(
			'key'     => 'one_of',
			'type'    => 'toggle',
			'label'   => __( 'One of several: at least one must be chosen', 'liberonda-forms' ),
			'help'    => __( 'Turn this on for each product of the group. A line above the first one says it.', 'liberonda-forms' ),
			'default' => false,
			'group'   => 'content',
		);
		foreach ( self::limits() as $limit ) {
			$settings[] = $limit + array( 'show_if' => array( 'sold' => 'many' ) );
		}

		return $settings;
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'price'    => '',
			'currency' => 'EUR',
			'image'    => 0,
			'sold'     => 'many',
			'min'      => '0',
			'max'      => '',
			'step'     => '1',
			'one_of'   => false,
			// Seen in the box, and as good as no answer.
			'default'  => '0',
		);
	}

	/** Number settings. */
	protected function numbers(): array {
		return parent::numbers() + array( 'price' => 'decimal' );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field = parent::sanitize_config( $field );
		unset( $field['product_field'] );
		$field['price']    = $this->keep_number( $field, 'price', '' );
		$field['currency'] = Money::code( isset( $field['currency'] ) ? $field['currency'] : '' );
		$field['image']    = isset( $field['image'] ) && is_scalar( $field['image'] ) ? absint( $field['image'] ) : 0;
		$field['sold']     = isset( $field['sold'] ) && 'once' === $field['sold'] ? 'once' : 'many';
		$field['one_of']   = ! empty( $field['one_of'] ) && rest_sanitize_boolean( $field['one_of'] );

		return $field;
	}

	/**
	 * A tick is one, whatever is sent.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = parent::parse( $raw, $field );

		return 'once' === $field['sold'] && '' !== $value ? ( '0' === $value ? '0' : '1' ) : $value;
	}

	/**
	 * A product that is ticked has no limits.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		return parent::problems( 'once' === $field['sold'] ? array( 'min' => '', 'max' => '' ) + $field : $field );
	}

	/**
	 * The products of which at least one must be chosen, in the order of the form.
	 *
	 * @param array $fields Fields of a document.
	 * @return array Key => field.
	 */
	public static function one_of( array $fields ): array {
		$group = array();
		foreach ( $fields as $field ) {
			if ( 'product' === $field['type'] && ! empty( $field['one_of'] ) ) {
				$group[ $field['key'] ] = $field;
			}
		}

		return $group;
	}

	/**
	 * What to say when none of them is.
	 *
	 * @param array $field The first of the group.
	 */
	public static function none_chosen( array $field ): string {
		return empty( $field['errors']['one_of'] ) ? __( 'Choose at least one product.', 'liberonda-forms' ) : (string) $field['errors']['one_of'];
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return parent::error_codes() + array( 'one_of' => __( 'Message when no product of the group is chosen', 'liberonda-forms' ) );
	}

	/** What to say when there is none. */
	protected function missing(): string {
		return __( 'Choose this product to continue.', 'liberonda-forms' );
	}

	/**
	 * One at most when it is ticked.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		return 'once' === $field['sold'] && '1' === $value ? array() : parent::check( $value, $field, $ctx );
	}

	/**
	 * Limits, words and price for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		$out = 'once' === $field['sold'] ? array( 'messages' => $this->said( $field, $lang, array( '' ) ) ) : parent::client( $field, $lang );
		if ( ! empty( $field['one_of'] ) ) {
			$out['data']['one_of']     = true;
			$out['messages']['one_of'] = self::none_chosen( $field );
		}

		return $out;
	}

	/**
	 * The card.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$id                 = $ctx['id'] . '-price';
		$ctx['describedby'] = trim( $ctx['describedby'] . ' ' . $id );
		$picture            = $field['image'] ? wp_get_attachment_image( $field['image'], 'medium', false, array( 'class' => 'lbf-product-image', 'loading' => 'lazy' ) ) : '';
		$price              = Money::show( $this->number_setting( $field, 'price' ) === null ? '0' : \Liberonda\Forms\Formula::decimal( (float) $field['price'], Money::decimals( $field['currency'] ) ), $field['currency'], $ctx['lang'] );
		if ( 'once' === $field['sold'] ) {
			$pick = '<label class="lbf-choice lbf-product-pick"><input type="checkbox" value="1" '
				. trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx ) ) . ( is_scalar( $value ) && (int) $value > 0 ? ' checked' : '' ) . '> <span>' . esc_html__( 'Add', 'liberonda-forms' ) . '</span></label>';
		} else {
			$pick = parent::control( $field, $value, $ctx );
		}

		return '<span class="lbf-product lbf-box' . ( $picture ? ' lbf-product-pictured' : '' ) . '">' . $picture
			. '<span class="lbf-product-price" id="' . esc_attr( $id ) . '">' . esc_html( $price ) . '</span>' . $pick . '</span>';
	}

	/**
	 * How many, and the price of one.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		// A product nobody took is not named in e-mails and lists.
		if ( $this->is_empty( $value ) ) {
			return '';
		}
		$price = $this->number_setting( $field, 'price' );
		$count = Number::show( $value, $lang, true );
		if ( null === $price ) {
			return $count;
		}

		return $count . " \u{00D7} " . Money::show( \Liberonda\Forms\Formula::decimal( $price, Money::decimals( $field['currency'] ) ), $field['currency'], $lang );
	}
}
