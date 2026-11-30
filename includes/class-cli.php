<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * WP-CLI commands for Sidcraft Search Boost Suite.
 *
 * ## EXAMPLES
 *
 *     wp sidcraft-seo audit
 *     wp sidcraft-seo sitemap generate --notify
 *     wp sidcraft-seo migrate yoast --dry-run
 *     wp sidcraft-seo redirects import redirects.csv
 */
class Sidcraft_RankBoost_Cli {

	private function out( $msg ) { WP_CLI::line( $msg ); }

	/**
	 * Run the SEO audit on every page and print the summary.
	 *
	 * ## OPTIONS
	 *
	 * [--summary-only]
	 * : Do not run the audit, only print the last summary.
	 */
	public function audit( $args, $assoc ) {
		if ( empty( $assoc['summary-only'] ) ) {
			Sidcraft_RankBoost_Audit::reset_marks(); $guard = 0;
			do { $more = Sidcraft_RankBoost_Audit::batch( 50, 20 ); $this->out( sprintf( 'Pages left: %d', (int) Sidcraft_RankBoost_Audit::pending() ) ); } while ( $more && ++$guard < 500 );
		}
		$s = Sidcraft_RankBoost_Audit::summary( true );
		WP_CLI::success( sprintf( '%d pages, average score %d (good %d, needs work %d, poor %d).', $s['total'], $s['avg'], $s['good'], $s['ok'], $s['bad'] ) );
		foreach ( $s['top'] as $id => $t ) { $this->out( sprintf( '  %4d  %s', $t['n'], $t['msg'] ) ); }
	}

	/**
	 * Build the sitemap files and optionally tell IndexNow search engines.
	 *
	 * ## OPTIONS
	 *
	 * [--notify]
	 * : Also send every address to IndexNow.
	 */
	public function sitemap( $args, $assoc ) {
		if ( 'generate' !== ( $args[0] ?? 'generate' ) ) { WP_CLI::error( 'Use: wp sidcraft-seo sitemap generate' ); }
		Sidcraft_RankBoost_Sitemap::bump(); $st = Sidcraft_RankBoost_Sitemap::stats();
		if ( Sidcraft_RankBoost_Sitemap::file_mode() ) { $w = Sidcraft_RankBoost_Sitemap::write_files(); is_wp_error( $w ) ? WP_CLI::warning( $w->get_error_message() ) : $this->out( sprintf( '%d files written.', $w['files'] ) ); }
		WP_CLI::success( sprintf( '%d addresses in %d files: %s', $st['urls'], $st['files'], Sidcraft_RankBoost_Sitemap::index_url() ) );
		if ( ! empty( $assoc['notify'] ) ) { $r = Sidcraft_RankBoost_IndexNow::submit_all(); is_wp_error( $r ) ? WP_CLI::warning( $r->get_error_message() ) : WP_CLI::success( sprintf( '%d addresses sent to IndexNow.', $r['count'] ) ); }
	}

	/**
	 * Import SEO data from another plugin (yoast, rankmath, aioseo, seopress).
	 *
	 * ## OPTIONS
	 *
	 * [<source>]
	 * : yoast, rankmath, aioseo or seopress. Without it the plugins found are listed.
	 *
	 * [--dry-run]
	 * : Count what would be imported, change nothing.
	 *
	 * [--overwrite]
	 * : Replace values that are already set here.
	 */
	public function migrate( $args, $assoc ) {
		if ( empty( $args[0] ) ) { foreach ( Sidcraft_RankBoost_Migrate::detect() as $k => $c ) { $this->out( sprintf( '%-9s pages %d, terms %d, authors %d, redirects %d, templates %d', $k, $c['posts'], $c['terms'], $c['users'], $c['redirects'], $c['settings'] ) ); } return; }
		$dry = ! empty( $assoc['dry-run'] ); $over = ! empty( $assoc['overwrite'] );
		foreach ( array( 'settings', 'posts', 'terms', 'users', 'redirects' ) as $stage ) {
			$cur = 0; $imp = 0; $skip = 0;
			do { $r = Sidcraft_RankBoost_Migrate::step( $args[0], $stage, $cur, $over, $dry ); if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); } $imp += $r['imported']; $skip += $r['skipped']; $cur = $r['cursor']; } while ( ! $r['done'] );
			$this->out( sprintf( '%-10s %d %s, %d skipped', $stage, $imp, $dry ? 'would be imported' : 'imported', $skip ) );
		}
		WP_CLI::success( $dry ? 'Test finished. Nothing was changed.' : 'Import finished.' );
	}

	/**
	 * Redirects: list, add, import or export.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, add, import or export.
	 *
	 * [<a>] [<b>]
	 * : For add: source and target. For import: a CSV file. For export: an optional file name.
	 *
	 * [--code=<code>]
	 * : 301, 302, 307, 308, 410 or 451.
	 *
	 * [--kind=<kind>]
	 * : exact, prefix or regex.
	 */
	public function redirects( $args, $assoc ) {
		$act = $args[0] ?? 'list';
		if ( 'list' === $act ) { foreach ( Sidcraft_RankBoost_Rest::redirects_list() as $r ) { $this->out( sprintf( '%-6s %s  %s -> %s', $r['kind'] . '/' . $r['code'], '', $r['source'], $r['target'] ) ); } return; }
		if ( 'add' === $act ) { Sidcraft_RankBoost_Redirects::add( (string) ( $args[1] ?? '' ), (string) ( $args[2] ?? '' ), 0, (int) ( $assoc['code'] ?? 301 ), (string) ( $assoc['kind'] ?? 'exact' ) ) ? WP_CLI::success( 'Saved.' ) : WP_CLI::error( 'Not saved: check the addresses.' ); return; }
		if ( 'import' === $act ) { $f = (string) ( $args[1] ?? '' ); if ( ! is_readable( $f ) ) { WP_CLI::error( 'File not readable.' ); } list( $a, $s ) = Sidcraft_RankBoost_Redirects::import_csv( (string) file_get_contents( $f ) ); WP_CLI::success( sprintf( '%d added, %d skipped.', $a, $s ) ); return; } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file given on the command line.
		if ( 'export' === $act ) { $csv = Sidcraft_RankBoost_Redirects::export_csv(); if ( ! empty( $args[1] ) ) { file_put_contents( $args[1], $csv ); WP_CLI::success( 'Written to ' . $args[1] ); } else { $this->out( rtrim( $csv ) ); } return; } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file given on the command line.
		WP_CLI::error( 'Unknown action.' );
	}

	/**
	 * Search Console: sync the data, or email the weekly report.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : sync, digest or status.
	 */
	public function insights( $args ) {
		$a = $args[0] ?? 'status';
		if ( 'sync' === $a ) { $r = Sidcraft_RankBoost_Gsc::sync(); is_wp_error( $r ) ? WP_CLI::error( $r->get_error_message() ) : WP_CLI::success( sprintf( '%d pages, %d rows.', $r['pages'], $r['rows'] ) ); }
		elseif ( 'digest' === $a ) { Sidcraft_RankBoost_Gsc::digest(); WP_CLI::success( 'Report sent (if switched on).' ); }
		else { $this->out( Sidcraft_RankBoost_Google::connected() ? 'Connected. Last sync: ' . wp_json_encode( Sidcraft_RankBoost_Gsc::last() ) : 'Not connected.' ); }
	}

	/**
	 * Autopilot: run the safe repairs, or undo every logged change.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : run or undo-all.
	 */
	public function autopilot( $args ) {
		if ( 'undo-all' === ( $args[0] ?? '' ) ) { global $wpdb; $n = 0; foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE undone = 0 ORDER BY id DESC', Sidcraft_RankBoost_Autopilot::table() ) ) as $id ) { if ( true === Sidcraft_RankBoost_Autopilot::undo( $id ) ) { $n++; } } WP_CLI::success( $n . ' changes put back.' ); return; } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		WP_CLI::success( Sidcraft_RankBoost_Autopilot::run() . ' changes made.' );
	}

	/**
	 * Write llms.txt into the site folder.
	 */
	public function llms() {
		require_once ABSPATH . 'wp-admin/includes/file.php'; delete_transient( 'sidcraft_rankboost_llms' ); $f = trailingslashit( get_home_path() ) . 'llms.txt';
		false !== file_put_contents( $f, Sidcraft_RankBoost_Files::llms_text() ) ? WP_CLI::success( 'Written to ' . $f ) : WP_CLI::error( 'Could not write ' . $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a public text file in the site folder.
	}
}
