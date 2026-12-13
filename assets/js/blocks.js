/**
 * Editor registration for the plugin's three dynamic blocks.
 *
 * Each block renders server-side, so `save` returns null and the editor
 * shows a configuration placeholder.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var components = wp.components;
	var config = window.wpaiabBlocks || {};

	/**
	 * Consistent editor placeholder.
	 *
	 * @param {string} title Block title.
	 * @param {string} body  Explanatory text.
	 * @return {Object} Element.
	 */
	function placeholder( title, body ) {
		return el(
			components.Placeholder,
			{ icon: 'superhero-alt', label: title },
			el( 'p', null, body )
		);
	}

	registerBlockType( 'wp-ai-agent-bridge/summary', {
		title: __( 'AI Summary', 'wp-ai-agent-bridge' ),
		description: __(
			'Generates and caches a summary of this post. The result is produced once and reused until the post is edited.',
			'wp-ai-agent-bridge'
		),
		icon: 'excerpt-view',
		category: 'wpaiab',
		edit: function ( props ) {
			var blockProps = useBlockProps ? useBlockProps() : {};

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Summary settings', 'wp-ai-agent-bridge' ) },
						el( components.SelectControl, {
							label: __( 'Task', 'wp-ai-agent-bridge' ),
							value: props.attributes.task,
							options: [
								{ label: __( 'Summarize', 'wp-ai-agent-bridge' ), value: 'summarize' },
								{ label: __( 'Outline', 'wp-ai-agent-bridge' ), value: 'outline' },
								{ label: __( 'Key points', 'wp-ai-agent-bridge' ), value: 'excerpt' },
							],
							onChange: function ( value ) {
								props.setAttributes( { task: value } );
							},
						} ),
						el( components.TextControl, {
							label: __( 'Heading', 'wp-ai-agent-bridge' ),
							value: props.attributes.heading,
							onChange: function ( value ) {
								props.setAttributes( { heading: value } );
							},
						} )
					)
				),
				placeholder(
					__( 'AI Summary', 'wp-ai-agent-bridge' ),
					__(
						'The summary is generated when the page is first viewed and cached until the post changes.',
						'wp-ai-agent-bridge'
					)
				)
			);
		},
		save: function () {
			return null;
		},
	} );

	registerBlockType( 'wp-ai-agent-bridge/chat', {
		title: __( 'AI Chat', 'wp-ai-agent-bridge' ),
		description: __( 'An inline chat box that answers questions about this page.', 'wp-ai-agent-bridge' ),
		icon: 'format-chat',
		category: 'wpaiab',
		edit: function ( props ) {
			var blockProps = useBlockProps ? useBlockProps() : {};

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Chat settings', 'wp-ai-agent-bridge' ) },
						el( components.TextControl, {
							label: __( 'Greeting', 'wp-ai-agent-bridge' ),
							value: props.attributes.greeting,
							onChange: function ( value ) {
								props.setAttributes( { greeting: value } );
							},
						} ),
						el( components.TextControl, {
							label: __( 'Input placeholder', 'wp-ai-agent-bridge' ),
							value: props.attributes.placeholder,
							onChange: function ( value ) {
								props.setAttributes( { placeholder: value } );
							},
						} )
					)
				),
				placeholder(
					__( 'AI Chat', 'wp-ai-agent-bridge' ),
					__(
						'Visitors can ask questions about this page. Anonymous access follows the "Allow public chat" setting.',
						'wp-ai-agent-bridge'
					)
				)
			);
		},
		save: function () {
			return null;
		},
	} );

	registerBlockType( 'wp-ai-agent-bridge/search', {
		title: __( 'AI Search', 'wp-ai-agent-bridge' ),
		description: __( 'Semantic search across indexed posts.', 'wp-ai-agent-bridge' ),
		icon: 'search',
		category: 'wpaiab',
		edit: function ( props ) {
			var blockProps = useBlockProps ? useBlockProps() : {};

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Search settings', 'wp-ai-agent-bridge' ) },
						el( components.TextControl, {
							label: __( 'Placeholder', 'wp-ai-agent-bridge' ),
							value: props.attributes.placeholder,
							onChange: function ( value ) {
								props.setAttributes( { placeholder: value } );
							},
						} ),
						el( components.RangeControl, {
							label: __( 'Results', 'wp-ai-agent-bridge' ),
							value: props.attributes.limit,
							min: 1,
							max: 20,
							onChange: function ( value ) {
								props.setAttributes( { limit: value } );
							},
						} )
					)
				),
				placeholder(
					__( 'AI Search', 'wp-ai-agent-bridge' ),
					config.embeddingsEnabled
						? __( 'Searches the embedding index built from your published posts.', 'wp-ai-agent-bridge' )
						: __(
								'Embeddings are switched off, so this block will not render. Enable them in AI Bridge settings.',
								'wp-ai-agent-bridge'
						  )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
