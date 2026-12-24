<?php
declare( strict_types = 1 );

/**
 * Tests for the WC_Admin_Exporters class.
 *
 * @covers WC_Admin_Exporters
 */
class WC_Admin_Exporters_Test extends WC_Unit_Test_Case {

	/**
	 * The System Under Test.
	 *
	 * @var WC_Admin_Exporters
	 */
	private $sut;

	/**
	 * The path of the export file.
	 *
	 * @var string
	 */
	private $file_path;

	/**
	 * Set up an authorized export request.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-exporters.php';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->sut       = new WC_Admin_Exporters();
		$this->file_path = wp_upload_dir()['basedir'] . '/wc-admin-exporters-test.csv';

		$_POST                = array( 'filename' => 'wc-admin-exporters-test.csv' );
		$_REQUEST['security'] = wp_create_nonce( 'wc-product-export' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static fn() => static function () {
				throw new WPDieException();
			}
		);
	}

	/**
	 * Remove the request data and the export files.
	 */
	public function tearDown(): void {
		$_POST = array();
		unset( $_REQUEST['security'] );
		wp_delete_file( $this->file_path );
		wp_delete_file( $this->file_path . '.headers' );

		parent::tearDown();
	}

	/**
	 * @testdox The export step succeeds when its data is written to the export file.
	 */
	public function test_product_export_succeeds_when_the_file_is_written(): void {
		$response = $this->do_ajax_product_export();

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'done', $response['data']['step'] );
	}

	/**
	 * @testdox The export step returns an error when its data cannot be written to the export file.
	 */
	public function test_product_export_reports_a_failed_write(): void {
		WC_Helper_Product::create_simple_product();
		// fwrite() fails on a read-only handle.
		add_filter( 'woocommerce_csv_exporter_fopen_mode', static fn() => 'r' );

		$response = $this->do_ajax_product_export();

		$this->assertFalse( $response['success'], 'An incomplete file must not be offered for download.' );
		$this->assertStringContainsString( 'could not be written', $response['data']['message'] );
	}

	/**
	 * Run one export step and return the decoded response.
	 *
	 * @return array
	 */
	private function do_ajax_product_export(): array {
		set_error_handler( '__return_true', E_NOTICE | E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- A failed fwrite() raises a notice, and headers are already sent.
		ob_start();
		try {
			$this->sut->do_ajax_product_export();
		} catch ( WPDieException $e ) {
			unset( $e );
		} finally {
			$output = ob_get_clean();
			restore_error_handler();
		}

		return json_decode( $output, true );
	}
}
