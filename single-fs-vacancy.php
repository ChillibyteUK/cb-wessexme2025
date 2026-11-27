<?php
/**
 * The template for a single vacancy.
 *
 * Vacancies are not posts on this site. They are read from the Wessex Fire &
 * Security site, and this template is loaded for {vacancies page}/{job-slug}/
 * by cb_fs_jobs_template() in inc/cb-fs-jobs.php.
 *
 * @package cb-wessexme2025
 */

defined( 'ABSPATH' ) || exit;

$job = cb_fs_jobs_current();
if ( ! $job ) {
	return;
}

/**
 * Where "Apply" goes. Applications are handled by the form on the original
 * job page, so there is one form and one inbox for both sites. The anchor is
 * the ID Contact Form 7 gives that form (form 2143 on the FS site).
 */
$apply_url = apply_filters( 'cb_fs_jobs_apply_url', $job['url'] . '#wpcf7-f2143-p' . $job['id'] . '-o1', $job );
$list_url  = get_permalink( cb_fs_jobs_page_id() );

get_header();
?>
<main id="main" class="vacancy">
	<section class="breadcrumbs container-xl pt-4">
	<?php
	if ( function_exists( 'yoast_breadcrumb' ) ) {
		yoast_breadcrumb( '<p id="breadcrumbs">', '</p>' );
	}
	?>
	</section>
	<div class="container-xl">
		<h1 class="mb-4 dot"><?= esc_html( $job['title'] ); ?></h1>
		<div class="row g-4 pb-5">
			<div class="col-lg-4">
				<div class="sidebar">
					<h3>Key Facts</h3>
					<div class="sidebar__grid">
					<?php
					if ( $job['location'] ) {
						?>
						<div class="sidebar__title">Location:</div>
						<div class="sidebar__value"><?= esc_html( $job['location'] ); ?></div>
						<?php
					}
					if ( $job['categories'] ) {
						?>
						<div class="sidebar__title">Company:</div>
						<div class="sidebar__value"><?= esc_html( implode( ', ', $job['categories'] ) ); ?></div>
						<?php
					}
					if ( $job['date'] ) {
						?>
						<div class="sidebar__title">Posted:</div>
						<div class="sidebar__value"><?= esc_html( date_i18n( 'j F Y', $job['date'] ) ); ?></div>
						<?php
					}
					?>
					</div>
					<div class="text-center">
						<a href="<?= esc_url( $apply_url ); ?>" class="btn btn-primary">Apply for this role</a>
					</div>
				</div>
			</div>
			<div class="col-lg-8 vacancy__content">
				<?= $job['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- passed through wp_kses_post() when fetched. ?>
				<div class="vacancy__actions d-flex flex-wrap gap-3 justify-content-between mt-4">
					<a href="<?= esc_url( $list_url ); ?>" class="btn btn-previous btn-primary">All vacancies</a>
					<a href="<?= esc_url( $apply_url ); ?>" class="btn btn-primary">Apply for this role</a>
				</div>
			</div>
		</div>
	</div>
</main>
<?php
get_footer();
