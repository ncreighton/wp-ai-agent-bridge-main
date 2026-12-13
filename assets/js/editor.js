/**
 * Block editor sidebar for the AI content assistant.
 *
 * Written against the runtime `wp.*` globals so the plugin ships without a
 * build step.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.editPost ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginSidebar = wp.editPost.PluginSidebar;
	var PluginSidebarMoreMenuItem = wp.editPost.PluginSidebarMoreMenuItem;
	var components = wp.components;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;
	var select = wp.data.select;
	var dispatch = wp.data.dispatch;

	var settings = window.wpaiabEditor || {};
	var tasks = settings.tasks || [];
	var languages = settings.languages || [];

	/**
	 * REST path for this site, derived from the localised absolute URL.
	 */
	var REST_PATH = '/' + ( settings.restUrl || '' ).split( '/wp-json/' ).pop();

	/**
	 * Tasks whose output has an obvious home on the post.
	 */
	var SAVEABLE = {
		excerpt: 'excerpt',
		meta_description: '_wpaiab_meta_description',
		keywords: '_wpaiab_keywords',
	};

	/**
	 * The sidebar panel.
	 *
	 * @return {Object} Element tree.
	 */
	function Assistant() {
		var taskState = useState( tasks.length ? tasks[ 0 ].slug : 'summarize' );
		var task = taskState[ 0 ];
		var setTask = taskState[ 1 ];

		var languageState = useState( languages.length ? languages[ 0 ] : 'English' );
		var language = languageState[ 0 ];
		var setLanguage = languageState[ 1 ];

		var instructionsState = useState( '' );
		var instructions = instructionsState[ 0 ];
		var setInstructions = instructionsState[ 1 ];

		var outputState = useState( '' );
		var output = outputState[ 0 ];
		var setOutput = outputState[ 1 ];

		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];

		var errorState = useState( '' );
		var error = errorState[ 0 ];
		var setError = errorState[ 1 ];

		/**
		 * Read the post body from the editor store.
		 *
		 * @return {string} Plain text source.
		 */
		function sourceText() {
			var editor = select( 'core/editor' );

			if ( ! editor ) {
				return '';
			}

			var title = editor.getEditedPostAttribute( 'title' ) || '';
			var content = editor.getEditedPostContent() || '';

			// Strip block comments and tags; the model does not need markup.
			content = content
				.replace( /<!--[\s\S]*?-->/g, '' )
				.replace( /<[^>]+>/g, ' ' )
				.replace( /\n{3,}/g, '\n\n' );

			return ( title + '\n\n' + content ).trim();
		}

		/**
		 * Show a transient editor notice.
		 *
		 * @param {string} message Notice text.
		 */
		function notify( message ) {
			var notices = dispatch( 'core/notices' );

			if ( notices ) {
				notices.createNotice( 'success', message, { type: 'snackbar' } );
			}
		}

		/**
		 * Call the /content endpoint.
		 */
		function run() {
			var text = sourceText();

			if ( ! text ) {
				setError( __( 'Add some content before running the assistant.', 'wp-ai-agent-bridge' ) );
				return;
			}

			setBusy( true );
			setError( '' );
			setOutput( '' );

			apiFetch( {
				path: REST_PATH + '/content',
				method: 'POST',
				data: {
					task: task,
					text: text,
					language: 'translate' === task ? language : undefined,
					instructions: instructions || undefined,
					post_id: select( 'core/editor' ).getCurrentPostId(),
				},
			} )
				.then( function ( response ) {
					setOutput( response.result );
				} )
				.catch( function ( err ) {
					setError( err.message || __( 'The request failed.', 'wp-ai-agent-bridge' ) );
				} )
				.then( function () {
					setBusy( false );
				} );
		}

		/**
		 * Append the output to the post as a paragraph block.
		 */
		function insert() {
			var block = wp.blocks.createBlock( 'core/paragraph', { content: output } );
			dispatch( 'core/block-editor' ).insertBlocks( block );
			notify( __( 'Inserted into the post.', 'wp-ai-agent-bridge' ) );
		}

		/**
		 * Write the output to the field the task targets.
		 */
		function save() {
			var target = SAVEABLE[ task ];

			if ( ! target ) {
				return;
			}

			if ( 'excerpt' === target ) {
				dispatch( 'core/editor' ).editPost( { excerpt: output } );
			} else {
				var meta = {};
				meta[ target ] = output;
				dispatch( 'core/editor' ).editPost( { meta: meta } );
			}

			notify( __( 'Saved to the post. Remember to update.', 'wp-ai-agent-bridge' ) );
		}

		var children = [
			el( components.SelectControl, {
				key: 'task',
				label: __( 'Task', 'wp-ai-agent-bridge' ),
				value: task,
				options: tasks.map( function ( item ) {
					return { label: item.label, value: item.slug };
				} ),
				onChange: setTask,
			} ),
		];

		if ( 'translate' === task ) {
			children.push(
				el( components.SelectControl, {
					key: 'language',
					label: __( 'Target language', 'wp-ai-agent-bridge' ),
					value: language,
					options: languages.map( function ( item ) {
						return { label: item, value: item };
					} ),
					onChange: setLanguage,
				} )
			);
		}

		children.push(
			el( components.TextareaControl, {
				key: 'instructions',
				label: __( 'Extra instructions (optional)', 'wp-ai-agent-bridge' ),
				value: instructions,
				rows: 2,
				onChange: setInstructions,
			} ),
			el(
				components.Button,
				{
					key: 'run',
					variant: 'primary',
					isBusy: busy,
					disabled: busy,
					onClick: run,
				},
				busy ? __( 'Generating…', 'wp-ai-agent-bridge' ) : __( 'Generate', 'wp-ai-agent-bridge' )
			)
		);

		if ( error ) {
			children.push(
				el(
					components.Notice,
					{
						key: 'error',
						status: 'error',
						isDismissible: false,
					},
					error
				)
			);
		}

		if ( output ) {
			var actions = [
				el(
					components.Button,
					{
						key: 'insert',
						variant: 'secondary',
						onClick: insert,
					},
					__( 'Insert into post', 'wp-ai-agent-bridge' )
				),
			];

			if ( SAVEABLE[ task ] ) {
				actions.push(
					el(
						components.Button,
						{
							key: 'save',
							variant: 'secondary',
							onClick: save,
						},
						__( 'Save to field', 'wp-ai-agent-bridge' )
					)
				);
			}

			children.push(
				el( components.TextareaControl, {
					key: 'output',
					label: __( 'Result', 'wp-ai-agent-bridge' ),
					value: output,
					rows: 10,
					onChange: setOutput,
				} ),
				el( 'div', { key: 'actions', className: 'wpaiab-sidebar__actions' }, actions )
			);
		}

		return el(
			'div',
			{ className: 'wpaiab-sidebar' },
			el( components.PanelBody, { initialOpen: true }, children )
		);
	}

	registerPlugin( 'wpaiab-assistant', {
		icon: 'superhero-alt',
		render: function () {
			return el(
				wp.element.Fragment,
				null,
				el(
					PluginSidebarMoreMenuItem,
					{ target: 'wpaiab-assistant-sidebar', icon: 'superhero-alt' },
					__( 'AI Assistant', 'wp-ai-agent-bridge' )
				),
				el(
					PluginSidebar,
					{
						name: 'wpaiab-assistant-sidebar',
						title: __( 'AI Assistant', 'wp-ai-agent-bridge' ),
						icon: 'superhero-alt',
					},
					el( Assistant, null )
				)
			);
		},
	} );
} )( window.wp );
