<?php
/**
 * Plugin Name: JetEngine Query Builder & Elementor Pro Loop
 * Plugin URI:  https://crocoblock.com/plugins/jetengine/
 * Description: Allow to use Posts and Relations Queries from JetEngine Query Builder with Elementor Pro Loop.
 * Version:     1.0.1
 * Author:      Crocoblock
 * Author URI:  https://crocoblock.com/
 * Text Domain: jet-engine
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Domain Path: /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die();
}

class JE_Query_Builder_EPro_Loop {

	protected $base_id = 'query-builder-';
	protected $relations_query_type = 'relations-query';

	public function __construct() {
		add_filter( 'elementor/query/query_args', [ $this, 'apply_query_args' ], 10, 2 );
	}

	/**
	 * Apply Query Builder arguments for EPro Queries
	 * 
	 * @param  array  $query_args 
	 * @param  object $widget     [description]
	 * @return array
	 */
	public function apply_query_args( $query_args, $widget ) {

		$query = $this->get_widget_query( $widget );

		if ( $query ) {
			$query_args = $this->get_elementor_query_args( $query, $query_args );
		}

		return $query_args;
	}

	/**
	 * Get WP_Query-compatible args for Elementor Pro Loop.
	 *
	 * @param  object $query       Query Builder query instance.
	 * @param  array  $source_args Elementor query args before this add-on changes them.
	 * @return array
	 */
	public function get_elementor_query_args( $query, $source_args = [] ) {

		if ( $this->is_relations_query( $query ) ) {
			return $this->get_relations_query_args( $query, $source_args );
		}

		return $this->maybe_add_paged( $query->get_query_args(), $source_args );
	}

	/**
	 * Check if the given Query Builder query is a Relations Query.
	 *
	 * @param  object $query Query Builder query instance.
	 * @return bool
	 */
	public function is_relations_query( $query ) {

		if ( isset( $query->query_type ) && $this->relations_query_type === $query->query_type ) {
			return true;
		}

		return is_a( $query, '\Jet_Engine\Relations\Query_Builder\Relations_Query' );
	}

	/**
	 * Prepare Relations Query args for Elementor Pro Loop.
	 *
	 * Elementor Pro Loop renders posts, so relation queries are supported only
	 * when the queried relation side resolves to a post type.
	 *
	 * @param  object $query       Relations Query instance.
	 * @param  array  $source_args Elementor query args before this add-on changes them.
	 * @return array
	 */
	public function get_relations_query_args( $query, $source_args = [] ) {

		if ( ! $this->is_posts_relations_query( $query ) ) {
			return $this->get_empty_posts_query_args();
		}

		if ( is_callable( [ $query, 'setup_query' ] ) ) {
			$query->setup_query();
		}

		$page = $this->get_current_page( $source_args );

		if ( $page && is_callable( [ $query, 'set_filtered_prop' ] ) ) {
			$query->set_filtered_prop( '_page', $page );
		}

		if ( ! is_callable( [ $query, 'get_current_query' ] ) ) {
			return $this->get_empty_posts_query_args();
		}

		$current_query = $query->get_current_query();

		if ( ! is_object( $current_query ) || ! is_callable( [ $current_query, 'get_final_query' ] ) ) {
			return $this->get_empty_posts_query_args();
		}

		$query_args = $current_query->get_final_query();

		if ( empty( $query_args ) || empty( $query_args['post__in'] ) ) {
			return $this->get_empty_posts_query_args( $query_args );
		}

		if ( ! empty( $query_args['_query_type'] ) && 'posts' !== $query_args['_query_type'] ) {
			return $this->get_empty_posts_query_args();
		}

		$query_args = $this->prepare_relations_posts_query_args( $query_args );

		return $this->maybe_add_paged( $query_args, $source_args );
	}

	/**
	 * Check if a Relations Query resolves to related posts.
	 *
	 * @param  object $query Relations Query instance.
	 * @return bool
	 */
	public function is_posts_relations_query( $query ) {

		$query_args = isset( $query->query ) && is_array( $query->query ) ? $query->query : [];

		if ( empty( $query_args ) || ! is_array( $query_args ) ) {
			return false;
		}

		$relation = is_callable( [ $query, 'get_relation' ] ) ? $query->get_relation( $query_args ) : false;

		if ( ! $relation || ! is_callable( [ $relation, 'get_object_type_for' ] ) ) {
			return false;
		}

		$rel_object   = isset( $query_args['rel_object'] ) ? $query_args['rel_object'] : 'child_object';
		$queried_type = $relation->get_object_type_for( $rel_object );

		if ( ! is_object( $queried_type ) || ! is_callable( [ $queried_type, 'get_query_type' ] ) ) {
			return false;
		}

		return ( 'posts' === $queried_type->get_query_type() );
	}

	/**
	 * Remove Relations Query internals before passing args to WP_Query.
	 *
	 * @param  array $query_args WP_Query args from JetEngine relation type adapter.
	 * @return array
	 */
	public function prepare_relations_posts_query_args( $query_args = [] ) {

		$relation_only_args = [
			'rel_id',
			'rel_object',
			'rel_object_from',
			'rel_object_var',
			'related_items_ids',
			'max_items',
			'page',
			'include',
			'exclude',
			'_query_type',
			'queried_object_id',
			'filtered_query',
		];

		foreach ( $relation_only_args as $arg ) {
			if ( isset( $query_args[ $arg ] ) ) {
				unset( $query_args[ $arg ] );
			}
		}

		$query_args['ignore_sticky_posts'] = true;

		return $query_args;
	}

	/**
	 * Return WP_Query args that intentionally produce no posts.
	 *
	 * @param  array $query_args Query args to preserve where possible.
	 * @return array
	 */
	public function get_empty_posts_query_args( $query_args = [] ) {

		if ( ! is_array( $query_args ) ) {
			$query_args = [];
		}

		$query_args = $this->prepare_relations_posts_query_args( $query_args );

		$query_args['post__in']            = [ 0 ];
		$query_args['ignore_sticky_posts'] = true;

		if ( empty( $query_args['post_type'] ) ) {
			$query_args['post_type'] = 'any';
		}

		return $query_args;
	}

	/**
	 * Try to get Query Builder query for given widget
	 * 
	 * @param  object $widget EPro posts widget
	 * @return mixed
	 */
	public function get_widget_query( $widget ) {

		$query_id = $widget->get_settings( 'post_query_query_id' );

		if ( ! $query_id ) {
			return false;
		}

		$query_builder_id = false;

		if ( $query_id && false !== strpos( $query_id, $this->base_id ) ) {
			$query_builder_id = absint( str_replace( $this->base_id, '', $query_id ) );
		}

		if ( ! $query_builder_id ) {
			return false;
		}

		return \Jet_Engine\Query_Builder\Manager::instance()->get_query_by_id( $query_builder_id );

	}

	/**
	 * Check if we need to add a paged argument to the query
	 * 
	 * @param  array  $query_args Current query args
	 * @return array
	 */
	public function maybe_add_paged( $query_args = [], $source_args = [] ) {

		$page = $this->get_current_page( $source_args );

		if ( $page ) {
			$query_args['paged'] = $page;
		}

		return $query_args;

	}

	/**
	 * Get current Elementor/WordPress pagination page.
	 *
	 * @param  array $source_args Elementor query args before this add-on changes them.
	 * @return int
	 */
	public function get_current_page( $source_args = [] ) {

		if ( ! empty( $source_args['paged'] ) ) {
			return absint( $source_args['paged'] );
		}

		if ( ! empty( $source_args['page'] ) ) {
			return absint( $source_args['page'] );
		}

		global $wp;

		if ( ! empty( $wp->query_vars['paged'] ) ) {
			return absint( $wp->query_vars['paged'] );
		}

		if ( ! empty( $wp->query_vars['page'] ) ) {
			return absint( $wp->query_vars['page'] );
		}

		return 0;
	}

}

new JE_Query_Builder_EPro_Loop();
