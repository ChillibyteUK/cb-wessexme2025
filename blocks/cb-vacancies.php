<?php
/**
 * CB Vacancies
 *
 * Lists the open jobs managed on the Wessex Fire & Security site.
 * See inc/cb-fs-jobs.php for where the jobs come from.
 *
 * @package cb-wessexme2025
 */

defined( 'ABSPATH' ) || exit;

$heading   = get_field( 'vacancies_title' );
$intro     = get_field( 'vacancies_intro' );
$companies = array_filter( (array) get_field( 'vacancies_companies' ) );
$jobs      = cb_fs_jobs_get();

// Only keep jobs for the chosen companies. No choice means show them all.
if ( $companies ) {
	$jobs = array_filter(
		$jobs,
		function ( $job ) use ( $companies ) {
			return (bool) array_intersect( array_keys( $job['categories'] ), $companies );
		}
	);
}

$classes = 'vacancies py-5';
if ( ! empty( $block['className'] ) ) {
	$classes .= ' ' . $block['className'];
}
?>
<section class="<?= esc_attr( $classes ); ?>"<?= ! empty( $block['anchor'] ) ? ' id="' . esc_attr( $block['anchor'] ) . '"' : ''; ?>>
	<div class="container-xl">
		<?php
		if ( $heading ) {
			?>
		<h2 class="dot mb-4"><?= esc_html( $heading ); ?></h2>
			<?php
		}
		if ( $intro ) {
			?>
		<div class="vacancies__intro mb-4"><?= wp_kses_post( wpautop( $intro ) ); ?></div>
			<?php
		}

		if ( $jobs ) {
			?>
		<div class="vacancies__list">
			<?php
			foreach ( $jobs as $job ) {
				?>
			<a class="vacancies__item" href="<?= esc_url( cb_fs_jobs_job_url( $job ) ); ?>">
				<div class="vacancies__body">
					<h3 class="vacancies__title"><?= esc_html( $job['title'] ); ?></h3>
					<ul class="vacancies__meta">
						<?php
						if ( $job['location'] ) {
							?>
						<li><i class="fas fa-map-marker-alt" aria-hidden="true"></i> <?= esc_html( $job['location'] ); ?></li>
							<?php
						}
						if ( $job['categories'] ) {
							?>
						<li><i class="fas fa-building" aria-hidden="true"></i> <?= esc_html( implode( ', ', $job['categories'] ) ); ?></li>
							<?php
						}
						if ( $job['date'] ) {
							?>
						<li><i class="far fa-calendar" aria-hidden="true"></i> Posted <?= esc_html( date_i18n( 'j F Y', $job['date'] ) ); ?></li>
							<?php
						}
						?>
					</ul>
					<p class="vacancies__excerpt"><?= esc_html( $job['excerpt'] ); ?></p>
				</div>
				<span class="btn btn-primary vacancies__button">View role</span>
			</a>
				<?php
			}
			?>
		</div>
			<?php
		} else {
			?>
		<p class="vacancies__empty">We don't have any vacancies at the moment. Please check back soon.</p>
			<?php
		}
		?>
	</div>
</section>
