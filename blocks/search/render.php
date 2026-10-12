<?php
/**
 * Block render: the wrapper carries the color and spacing chosen in the editor.
 *
 * @package Tllocs
 */

defined( 'ABSPATH' ) || exit;

echo tllocs_markup_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	get_block_wrapper_attributes( array( 'class' => tllocs_root_class() ) )
);
