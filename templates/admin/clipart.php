<?php
/**
 * Clipart library view.
 *
 * @var list<array<string, mixed>> $items
 * @var array<string, string>      $categories
 * @var array<string, int>         $counts
 * @var int                        $total
 * @var string                     $filter
 * @var string                     $search
 * @var string                     $nonce
 * @var int                        $starterCount
 * @var int                        $maxMb
 * @var int                        $maxFiles
 * @var string                     $pageUrl
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
$category_options = static function ( string $selected, string $none_label ) use ( $categories ): void {
	echo '<option value="">' . esc_html( $none_label ) . '</option>';
	foreach ( $categories as $slug => $name ) {
		echo '<option value="' . esc_attr( (string) $slug ) . '"' . selected( $selected, (string) $slug, false ) . '>' . esc_html( $name ) . '</option>';
	}
};
?>
<div class="dsgn-library dsgn-clipart">
	<div class="dsgn-library__bar">
		<div>
			<h2><?php esc_html_e( 'Clipart', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Artwork shoppers can add from the Clipart panel of the designer, grouped by category with a search box. Products whose Designer tab turns off "Clipart library" do not show it.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
		</div>
		<div class="dsgn-library__actions">
			<details class="dsgn-library__more"><summary class="button"><?php esc_html_e( 'Starter clipart', 'visuaro-product-designer-for-woocommerce' ); ?></summary>
				<form method="post" class="dsgn-inline-form">
					<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="install_starter">
					<p class="description">
					<?php
					/* translators: %d: number of starter clipart items */
					echo esc_html( sprintf( __( 'The bundled pack has %d original vector shapes and icons (stars, badges, banners, arrows, sports balls, nature). Installing adds the ones missing from your library.', 'visuaro-product-designer-for-woocommerce' ), $starterCount ) );
					?>
					</p>
					<label><input type="checkbox" name="restore" value="1"> <?php esc_html_e( 'Also bring back starter items I removed', 'visuaro-product-designer-for-woocommerce' ); ?></label>
					<button class="button"><?php esc_html_e( 'Install starter clipart', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				</form>
			</details>
		</div>
	</div>

	<div class="dsgn-panel">
		<h2><?php esc_html_e( 'Upload clipart', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
		<p class="description">
		<?php
		/* translators: 1: maximum size per file in MB, 2: number of files per upload */
		echo esc_html( sprintf( __( 'PNG, JPG, WebP or SVG, up to %1$d MB each. Choose as many files as you like: they upload one by one (without JavaScript, up to %2$d per upload). Every file is checked by its content, SVG files are cleaned of scripts and links, and metadata is removed.', 'visuaro-product-designer-for-woocommerce' ), $maxMb, $maxFiles ) );
		?>
		</p>
		<?php
		/* translators: 1: file number, 2: number of files */
		$uploading = __( 'Uploading %1$d of %2$d...', 'visuaro-product-designer-for-woocommerce' );
		/* translators: 1: files added, 2: files that failed */
		$done = __( '%1$d added, %2$d failed.', 'visuaro-product-designer-for-woocommerce' );
		?>
		<form method="post" enctype="multipart/form-data" class="dsgn-inline-form" data-dsgn-clipart-upload
			data-uploading="<?php echo esc_attr( $uploading ); ?>"
			data-done="<?php echo esc_attr( $done ); ?>"
			data-max-bytes="<?php echo esc_attr( (string) ( $maxMb * 1024 * 1024 ) ); ?>"
			data-too-large="<?php esc_attr_e( 'File too large', 'visuaro-product-designer-for-woocommerce' ); ?>">
			<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="upload">
			<input type="file" name="clipart_files[]" accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml" multiple required>
			<label><?php esc_html_e( 'Category', 'visuaro-product-designer-for-woocommerce' ); ?> <select name="category"><?php $category_options( '', __( 'None', 'visuaro-product-designer-for-woocommerce' ) ); ?></select></label>
			<input type="text" name="new_category" maxlength="60" placeholder="<?php esc_attr_e( 'or a new category', 'visuaro-product-designer-for-woocommerce' ); ?>">
			<button class="button button-primary"><?php esc_html_e( 'Upload', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			<span class="dsgn-te-status" data-status role="status"></span>
			<ul class="dsgn-clipart__errors" data-errors></ul>
		</form>
	</div>

	<details class="dsgn-panel dsgn-clipart__categories">
		<summary><h2><?php esc_html_e( 'Categories', 'visuaro-product-designer-for-woocommerce' ); ?></h2></summary>
		<form method="post">
			<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="categories">
			<button type="submit" class="screen-reader-text" tabindex="-1"><?php esc_html_e( 'Save categories', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			<table class="widefat striped dsgn-table">
				<thead><tr><th><?php esc_html_e( 'Name', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Items', 'visuaro-product-designer-for-woocommerce' ); ?></th>
				<?php
				/**
				 * Fires in the header row of the clipart categories table, to add columns.
				 *
				 * @since 1.3.0
				 */
				do_action( 'visuaro/admin/clipart/columns' );
				?>
				<th></th></tr></thead>
				<tbody>
				<?php if ( array() === $categories ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No categories yet. Add one below or while uploading.', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $categories as $slug => $name ) : ?>
					<tr>
						<td><input type="text" name="category_names[<?php echo esc_attr( (string) $slug ); ?>]" value="<?php echo esc_attr( $name ); ?>" maxlength="60" class="regular-text" aria-label="<?php esc_attr_e( 'Category name', 'visuaro-product-designer-for-woocommerce' ); ?>"></td>
						<td><?php echo esc_html( (string) ( $counts[ $slug ] ?? 0 ) ); ?></td>
						<?php
						/**
						 * Fires in each row of the clipart categories table, to add fields (inside the categories form).
						 *
						 * @since 1.3.0
						 * @param string $slug Category slug.
						 * @param string $name Category name.
						 */
						do_action( 'visuaro/admin/clipart/row_fields', (string) $slug, $name );
						?>
						<td><button type="submit" name="delete_category" value="<?php echo esc_attr( (string) $slug ); ?>" class="button-link-delete" data-dsgn-confirm-click="<?php esc_attr_e( 'Delete this category? Its clipart stays in the library without a category.', 'visuaro-product-designer-for-woocommerce' ); ?>"><?php esc_html_e( 'Delete', 'visuaro-product-designer-for-woocommerce' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="dsgn-inline-form">
				<input type="text" name="category_name" maxlength="60" placeholder="<?php esc_attr_e( 'New category name', 'visuaro-product-designer-for-woocommerce' ); ?>">
				<button class="button button-primary"><?php esc_html_e( 'Save categories', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			</p>
		</form>
	</details>

	<form method="get" class="dsgn-inline-form dsgn-clipart__filter">
		<input type="hidden" name="page" value="visuaro-clipart">
		<select name="category" aria-label="<?php esc_attr_e( 'Filter by category', 'visuaro-product-designer-for-woocommerce' ); ?>">
			<option value="">
			<?php
			/* translators: %d: number of clipart items */
			echo esc_html( sprintf( __( 'All categories (%d)', 'visuaro-product-designer-for-woocommerce' ), $total ) );
			?>
			</option>
			<?php foreach ( $categories as $slug => $name ) : ?>
				<option value="<?php echo esc_attr( (string) $slug ); ?>" <?php selected( $filter, (string) $slug ); ?>><?php echo esc_html( sprintf( '%s (%d)', $name, (int) ( $counts[ $slug ] ?? 0 ) ) ); ?></option>
			<?php endforeach; ?>
			<option value="_none" <?php selected( $filter, '_none' ); ?>>
			<?php
			/* translators: %d: number of clipart items */
			echo esc_html( sprintf( __( 'Uncategorised (%d)', 'visuaro-product-designer-for-woocommerce' ), (int) ( $counts[''] ?? 0 ) ) );
			?>
			</option>
		</select>
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by name', 'visuaro-product-designer-for-woocommerce' ); ?>">
		<button class="button"><?php esc_html_e( 'Filter', 'visuaro-product-designer-for-woocommerce' ); ?></button>
		<?php if ( '' !== $filter || '' !== $search ) : ?>
			<a href="<?php echo esc_url( $pageUrl ); ?>"><?php esc_html_e( 'Show all', 'visuaro-product-designer-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</form>

	<?php if ( array() === $items ) : ?>
		<div class="dsgn-panel dsgn-empty-state"><p><?php echo esc_html( 0 === $total ? __( 'No clipart yet. Upload your own artwork or install the starter clipart.', 'visuaro-product-designer-for-woocommerce' ) : __( 'No clipart matches this filter.', 'visuaro-product-designer-for-woocommerce' ) ); ?></p></div>
	<?php else : ?>
	<form method="post" class="dsgn-clipart__grid-form">
		<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="save">
		<button type="submit" class="screen-reader-text" tabindex="-1"><?php esc_html_e( 'Save changes', 'visuaro-product-designer-for-woocommerce' ); ?></button>
		<div class="dsgn-inline-form dsgn-clipart__bulk">
			<label><input type="checkbox" data-dsgn-select-all> <?php esc_html_e( 'Select all', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<select name="bulk_action" aria-label="<?php esc_attr_e( 'Bulk action', 'visuaro-product-designer-for-woocommerce' ); ?>">
				<option value=""><?php esc_html_e( 'Bulk actions', 'visuaro-product-designer-for-woocommerce' ); ?></option>
				<option value="move"><?php esc_html_e( 'Move to category', 'visuaro-product-designer-for-woocommerce' ); ?></option>
				<option value="remove"><?php esc_html_e( 'Remove from library', 'visuaro-product-designer-for-woocommerce' ); ?></option>
			</select>
			<select name="bulk_category" aria-label="<?php esc_attr_e( 'Category', 'visuaro-product-designer-for-woocommerce' ); ?>"><?php $category_options( '', __( 'No category', 'visuaro-product-designer-for-woocommerce' ) ); ?></select>
			<input type="text" name="bulk_new_category" maxlength="60" placeholder="<?php esc_attr_e( 'or a new category', 'visuaro-product-designer-for-woocommerce' ); ?>">
			<button type="submit" name="bulk_apply" value="1" class="button" data-dsgn-confirm-click="<?php esc_attr_e( 'Apply this action to the selected clipart?', 'visuaro-product-designer-for-woocommerce' ); ?>"><?php esc_html_e( 'Apply', 'visuaro-product-designer-for-woocommerce' ); ?></button>
		</div>
		<div class="dsgn-cards dsgn-cards--clipart">
		<?php foreach ( $items as $item ) : ?>
			<?php
			$uuid  = (string) $item['id'];
			$thumb = (string) ( $item['preview'] ?? '' );
			$thumb = '' !== $thumb ? $thumb : (string) $item['url'];
			?>
			<div class="dsgn-tcard dsgn-ccard">
				<label class="dsgn-tcard__thumb dsgn-ccard__thumb">
					<input type="checkbox" class="dsgn-select-row dsgn-ccard__select" name="selected[]" value="<?php echo esc_attr( $uuid ); ?>" aria-label="<?php esc_attr_e( 'Select', 'visuaro-product-designer-for-woocommerce' ); ?>">
					<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy">
				</label>
				<div class="dsgn-tcard__body">
					<input type="text" name="items[<?php echo esc_attr( $uuid ); ?>][name]" value="<?php echo esc_attr( (string) $item['name'] ); ?>" maxlength="60" aria-label="<?php esc_attr_e( 'Name', 'visuaro-product-designer-for-woocommerce' ); ?>">
					<select name="items[<?php echo esc_attr( $uuid ); ?>][category]" aria-label="<?php esc_attr_e( 'Category', 'visuaro-product-designer-for-woocommerce' ); ?>"><?php $category_options( (string) $item['categoryId'], __( 'No category', 'visuaro-product-designer-for-woocommerce' ) ); ?></select>
					<?php
					/**
					 * Fires inside each clipart card of the library grid form, to add fields.
					 *
					 * @since 1.3.0
					 * @param array<string, mixed> $item Clipart payload (id, name, categoryId, category, format, width, height).
					 */
					do_action( 'visuaro/admin/clipart/item_fields', $item );
					?>
					<span class="dsgn-tcard__meta">
					<?php
					$size = 'svg' === $item['format'] ? 'SVG' : sprintf( '%s %d x %d px', strtoupper( (string) preg_replace( '#^image/#', '', (string) $item['mime'] ) ), (int) $item['width'], (int) $item['height'] );
					echo esc_html( '' !== (string) $item['starter'] ? $size . ', ' . __( 'starter pack', 'visuaro-product-designer-for-woocommerce' ) : $size );
					?>
					</span>
				</div>
				<div class="dsgn-tcard__actions">
					<button type="submit" name="remove_one" value="<?php echo esc_attr( $uuid ); ?>" class="button-link-delete" data-dsgn-confirm-click="<?php esc_attr_e( 'Remove this clipart from the library? Designs that already use it keep it.', 'visuaro-product-designer-for-woocommerce' ); ?>"><?php esc_html_e( 'Remove', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				</div>
			</div>
		<?php endforeach; ?>
		</div>
		<p><button class="button button-primary"><?php esc_html_e( 'Save changes', 'visuaro-product-designer-for-woocommerce' ); ?></button></p>
	</form>
	<?php endif; ?>
</div>
