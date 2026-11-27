<?php
/**
 * Vacancies pulled from the Wessex Fire & Security site.
 *
 * Jobs are managed in one place (WP Job Manager on wessexfs.com) and read here
 * through that site's public REST API, so nothing is edited on this site.
 *
 * - The list is shown by the "CB Vacancies" block (blocks/cb-vacancies.php).
 * - Each job gets a page on this site at {vacancies page}/{job-slug}/, rendered
 *   by single-fs-vacancy.php. "Vacancies page" is the published page that
 *   contains the block; it is detected when that page is saved.
 * - The list is cached for 30 minutes. If the FS site cannot be reached, the
 *   last good copy keeps being served.
 * - The address of a job that has closed redirects to the vacancies list.
 * - Editors can force a refresh by adding ?refresh_jobs=1 to any page URL.
 *
 * @package cb-wessexme2025
 */

defined( 'ABSPATH' ) || exit;

const CB_FS_JOBS_CACHE_KEY   = 'cb_fs_jobs';
const CB_FS_JOBS_BACKUP_KEY  = 'cb_fs_jobs_backup';
const CB_FS_JOBS_PAGE_KEY    = 'cb_fs_jobs_page_id';
const CB_FS_JOBS_REWRITE_KEY = 'cb_fs_jobs_rewrite';
const CB_FS_JOBS_QUERY_VAR   = 'cb_job';
const CB_FS_JOBS_BLOCK       = 'acf/cb-vacancies';

/* === Fetching and caching === */

/**
 * Base URL of the site the jobs are managed on.
 *
 * @return string
 */
function cb_fs_jobs_source() {
	return untrailingslashit( apply_filters( 'cb_fs_jobs_source', 'https://www.wessexfs.com' ) );
}

/**
 * GET a collection from the source site's REST API.
 *
 * @param string $route Route below /wp-json/wp/v2/.
 * @param array  $args  Query args.
 * @return array|WP_Error Array with 'items' and 'pages', or WP_Error.
 */
function cb_fs_jobs_request( $route, $args ) {
	$url      = add_query_arg( $args, cb_fs_jobs_source() . '/wp-json/wp/v2/' . $route );
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 8,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return new WP_Error( 'cb_fs_jobs_http', 'Unexpected response code ' . $code . ' from ' . $route );
	}

	// A firewall challenge or error page comes back as HTML, not a JSON list.
	$items = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $items ) || ( $items && ! isset( $items[0] ) ) ) {
		return new WP_Error( 'cb_fs_jobs_body', 'Response from ' . $route . ' was not a JSON list' );
	}

	return array(
		'items' => $items,
		'pages' => max( 1, (int) wp_remote_retrieve_header( $response, 'x-wp-totalpages' ) ),
	);
}

/**
 * Turn REST text (which has HTML entities encoded) into plain text.
 *
 * @param string $text Text from the API.
 * @return string
 */
function cb_fs_jobs_plain_text( $text ) {
	$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Fetch every open job from the source site.
 *
 * @return array|WP_Error List of jobs, newest first, or WP_Error.
 */
function cb_fs_jobs_fetch() {
	$terms = cb_fs_jobs_request(
		'job-categories',
		array(
			'per_page' => 100,
			'_fields'  => 'id,name,slug',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return $terms;
	}

	$categories = array();
	foreach ( $terms['items'] as $term ) {
		if ( isset( $term['id'], $term['slug'], $term['name'] ) ) {
			$categories[ (int) $term['id'] ] = array(
				'slug' => sanitize_title( $term['slug'] ),
				'name' => cb_fs_jobs_plain_text( $term['name'] ),
			);
		}
	}

	$jobs  = array();
	$page  = 1;
	$pages = 1;
	do {
		$result = cb_fs_jobs_request(
			'job-listings',
			array(
				'per_page' => 100,
				'page'     => $page,
				'_fields'  => 'id,slug,link,date,title,content,meta,job-categories',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$pages = min( 10, $result['pages'] );

		foreach ( $result['items'] as $item ) {
			$job = cb_fs_jobs_normalise( $item, $categories );
			if ( $job ) {
				$jobs[] = $job;
			}
		}
		++$page;
	} while ( $page <= $pages );

	return $jobs;
}

/**
 * Reduce one REST job to the fields this theme uses.
 *
 * @param array $item       Job from the REST API.
 * @param array $categories Category lookup keyed by term ID.
 * @return array|null Job, or null if it is unusable or already filled.
 */
function cb_fs_jobs_normalise( $item, $categories ) {
	if ( ! is_array( $item ) ) {
		return null;
	}

	$slug = sanitize_title( $item['slug'] ?? '' );
	$link = esc_url_raw( $item['link'] ?? '' );
	if ( '' === $slug || '' === $link ) {
		return null;
	}

	$meta = is_array( $item['meta'] ?? null ) ? $item['meta'] : array();
	if ( ! empty( $meta['_filled'] ) ) {
		return null;
	}

	$job_categories = array();
	foreach ( (array) ( $item['job-categories'] ?? array() ) as $term_id ) {
		if ( isset( $categories[ (int) $term_id ] ) ) {
			$job_categories[ $categories[ (int) $term_id ]['slug'] ] = $categories[ (int) $term_id ]['name'];
		}
	}

	$content = wp_kses_post( $item['content']['rendered'] ?? '' );

	return array(
		'id'         => (int) ( $item['id'] ?? 0 ),
		'slug'       => $slug,
		'title'      => cb_fs_jobs_plain_text( $item['title']['rendered'] ?? '' ),
		'url'        => $link,
		'date'       => (int) strtotime( $item['date'] ?? '' ),
		'location'   => cb_fs_jobs_plain_text( $meta['_job_location'] ?? '' ),
		'company'    => cb_fs_jobs_plain_text( $meta['_company_name'] ?? '' ),
		'categories' => $job_categories,
		'excerpt'    => wp_trim_words( cb_fs_jobs_plain_text( $content ), 30, '…' ),
		'content'    => $content,
	);
}

/**
 * Get the open jobs, from cache where possible.
 *
 * @param bool $force Skip the cache and fetch now.
 * @return array List of jobs, newest first. Empty if there are none.
 */
function cb_fs_jobs_get( $force = false ) {
	static $jobs = null;

	if ( null !== $jobs && ! $force ) {
		return $jobs;
	}

	$jobs = $force ? false : get_transient( CB_FS_JOBS_CACHE_KEY );
	if ( is_array( $jobs ) ) {
		return $jobs;
	}

	$fresh = cb_fs_jobs_fetch();
	if ( is_wp_error( $fresh ) ) {
		// Keep showing the last good list, and wait a few minutes before retrying.
		$jobs = get_option( CB_FS_JOBS_BACKUP_KEY, array() );
		$jobs = is_array( $jobs ) ? $jobs : array();
		set_transient( CB_FS_JOBS_CACHE_KEY, $jobs, 5 * MINUTE_IN_SECONDS );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'cb_fs_jobs: ' . $fresh->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return $jobs;
	}

	$jobs = $fresh;
	set_transient( CB_FS_JOBS_CACHE_KEY, $jobs, (int) apply_filters( 'cb_fs_jobs_cache_seconds', 30 * MINUTE_IN_SECONDS ) );
	update_option( CB_FS_JOBS_BACKUP_KEY, $jobs, false );

	return $jobs;
}

/**
 * Find one job by its slug.
 *
 * @param string $slug Job slug.
 * @return array|null
 */
function cb_fs_jobs_find( $slug ) {
	foreach ( cb_fs_jobs_get() as $job ) {
		if ( $job['slug'] === $slug ) {
			return $job;
		}
	}
	return null;
}

/**
 * Let editors refresh the list straight away with ?refresh_jobs=1.
 */
function cb_fs_jobs_maybe_refresh() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only clears a cache.
	if ( isset( $_GET['refresh_jobs'] ) && current_user_can( 'edit_posts' ) ) {
		cb_fs_jobs_get( true );
	}
}
add_action( 'init', 'cb_fs_jobs_maybe_refresh' );

/**
 * Offer the source site's job categories as choices on the block's filter.
 *
 * @param array $field ACF field.
 * @return array
 */
function cb_fs_jobs_company_choices( $field ) {
	$choices = array();
	foreach ( cb_fs_jobs_get() as $job ) {
		$choices += $job['categories'];
	}
	asort( $choices );
	$field['choices'] = $choices;
	return $field;
}
add_filter( 'acf/load_field/name=vacancies_companies', 'cb_fs_jobs_company_choices' );

/* === URLs and routing === */

/**
 * ID of the published page that holds the vacancies block.
 *
 * @return int 0 if there is not one yet.
 */
function cb_fs_jobs_page_id() {
	$page_id = (int) get_option( CB_FS_JOBS_PAGE_KEY, 0 );
	return ( $page_id && 'publish' === get_post_status( $page_id ) ) ? $page_id : 0;
}

/**
 * URL of a job's page on this site.
 *
 * @param array $job Job.
 * @return string Falls back to the job on the source site if there is no vacancies page.
 */
function cb_fs_jobs_job_url( $job ) {
	$page_id = cb_fs_jobs_page_id();
	if ( ! $page_id ) {
		return $job['url'];
	}
	return user_trailingslashit( trailingslashit( get_permalink( $page_id ) ) . $job['slug'] );
}

/**
 * Remember which page holds the vacancies block when it is saved.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function cb_fs_jobs_detect_page( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || 'publish' !== $post->post_status ) {
		return;
	}
	if ( has_block( CB_FS_JOBS_BLOCK, $post ) ) {
		update_option( CB_FS_JOBS_PAGE_KEY, (int) $post_id );
	} elseif ( (int) get_option( CB_FS_JOBS_PAGE_KEY, 0 ) === (int) $post_id ) {
		// The block was taken off the page that used to hold it.
		delete_option( CB_FS_JOBS_PAGE_KEY );
	}
}
add_action( 'save_post_page', 'cb_fs_jobs_detect_page', 10, 2 );

/**
 * Route {vacancies page}/{job-slug}/ to the vacancies page with the job set.
 *
 * Note this takes over direct child pages of the vacancies page.
 */
function cb_fs_jobs_rewrite() {
	$page_id = cb_fs_jobs_page_id();
	$uri     = $page_id ? get_page_uri( $page_id ) : '';

	if ( $uri ) {
		add_rewrite_rule(
			'^' . preg_quote( $uri, '#' ) . '/([^/]+)/?$',
			'index.php?pagename=' . $uri . '&' . CB_FS_JOBS_QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	// Rebuild the stored rules whenever the vacancies page or its address changes.
	if ( get_option( CB_FS_JOBS_REWRITE_KEY, '' ) !== $uri ) {
		update_option( CB_FS_JOBS_REWRITE_KEY, $uri );
		flush_rewrite_rules( false );
	}
}
add_action( 'init', 'cb_fs_jobs_rewrite', 99 );

/**
 * Register the job query var.
 *
 * @param array $vars Public query vars.
 * @return array
 */
function cb_fs_jobs_query_vars( $vars ) {
	$vars[] = CB_FS_JOBS_QUERY_VAR;
	return $vars;
}
add_filter( 'query_vars', 'cb_fs_jobs_query_vars' );

/**
 * Slug of the job requested on the vacancies page, if any.
 *
 * @return string
 */
function cb_fs_jobs_requested_slug() {
	$page_id = cb_fs_jobs_page_id();
	if ( ! $page_id || ! is_page( $page_id ) ) {
		return '';
	}
	return sanitize_title( (string) get_query_var( CB_FS_JOBS_QUERY_VAR, '' ) );
}

/**
 * The job being viewed, if this request is for a job page.
 *
 * @return array|null
 */
function cb_fs_jobs_current() {
	$slug = cb_fs_jobs_requested_slug();
	return '' === $slug ? null : cb_fs_jobs_find( $slug );
}

/**
 * Send visitors to the vacancies list when the job they asked for has closed
 * or never existed, rather than showing them a dead end.
 */
function cb_fs_jobs_redirect_missing() {
	if ( '' !== cb_fs_jobs_requested_slug() && ! cb_fs_jobs_current() ) {
		nocache_headers();
		wp_safe_redirect( get_permalink( cb_fs_jobs_page_id() ), 302 );
		exit;
	}
}
add_action( 'template_redirect', 'cb_fs_jobs_redirect_missing', 1 );

/**
 * Use the job template for job pages.
 *
 * @param string $template Template path.
 * @return string
 */
function cb_fs_jobs_template( $template ) {
	return cb_fs_jobs_current() ? CB_THEME_DIR . '/single-fs-vacancy.php' : $template;
}
add_filter( 'template_include', 'cb_fs_jobs_template' );

/* === Titles, meta and breadcrumbs for job pages === */

/**
 * Page title for a job page.
 *
 * @param string $title Current title.
 * @return string
 */
function cb_fs_jobs_document_title( $title ) {
	$job = cb_fs_jobs_current();
	return $job ? $job['title'] . ' - ' . get_bloginfo( 'name' ) : $title;
}
add_filter( 'pre_get_document_title', 'cb_fs_jobs_document_title', 20 );
add_filter( 'wpseo_title', 'cb_fs_jobs_document_title', 20 );

/**
 * Social title for a job page.
 *
 * @param string $title Current title.
 * @return string
 */
function cb_fs_jobs_social_title( $title ) {
	$job = cb_fs_jobs_current();
	return $job ? $job['title'] : $title;
}
add_filter( 'wpseo_opengraph_title', 'cb_fs_jobs_social_title', 20 );

/**
 * Meta description for a job page.
 *
 * @param string $description Current description.
 * @return string
 */
function cb_fs_jobs_description( $description ) {
	$job = cb_fs_jobs_current();
	return $job ? $job['excerpt'] : $description;
}
add_filter( 'wpseo_metadesc', 'cb_fs_jobs_description', 20 );
add_filter( 'wpseo_opengraph_desc', 'cb_fs_jobs_description', 20 );

/**
 * Point search engines at the original job on the source site, since the
 * same text is published on both sites.
 *
 * @param string $canonical Current canonical URL.
 * @return string
 */
function cb_fs_jobs_canonical( $canonical ) {
	$job = cb_fs_jobs_current();
	return $job ? $job['url'] : $canonical;
}
add_filter( 'get_canonical_url', 'cb_fs_jobs_canonical', 20 );
add_filter( 'wpseo_canonical', 'cb_fs_jobs_canonical', 20 );
add_filter( 'wpseo_opengraph_url', 'cb_fs_jobs_canonical', 20 );

/**
 * Add the job to the end of the Yoast breadcrumb trail.
 *
 * @param array $links Breadcrumb links.
 * @return array
 */
function cb_fs_jobs_breadcrumbs( $links ) {
	$job = cb_fs_jobs_current();
	if ( $job ) {
		$links[] = array(
			'url'  => cb_fs_jobs_job_url( $job ),
			'text' => $job['title'],
		);
	}
	return $links;
}
add_filter( 'wpseo_breadcrumb_links', 'cb_fs_jobs_breadcrumbs', 20 );
