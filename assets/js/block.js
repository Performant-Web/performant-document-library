/* The block's editor script: plain JavaScript on WordPress's globals, no build step (SPEC F5). */
( function ( wp ) {
	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const components = wp.components;
	const ORDER = [ 'category', 'type', 'version', 'date', 'file', 'details' ];
	const COLUMNS = {
		category: __( 'Categories', 'performant-document-library' ),
		type: __( 'Type', 'performant-document-library' ),
		version: __( 'Version', 'performant-document-library' ),
		date: __( 'Date', 'performant-document-library' ),
		file: __( 'File', 'performant-document-library' ),
		details: __( 'Extra details', 'performant-document-library' ),
	};
	const SORTS = [
		{ label: __( 'Title', 'performant-document-library' ), value: 'title' },
		{ label: __( 'Newest', 'performant-document-library' ), value: 'date' },
	];
	const HELP = __(
		'Ids or slugs, separated by commas. Empty: all.',
		'performant-document-library'
	);

	function text( props, name, label ) {
		return el( components.TextControl, {
			key: name,
			label,
			help: HELP,
			value: props.attributes[ name ],
			onChange( value ) {
				props.setAttributes( { [ name ]: value } );
			},
		} );
	}

	function toggle( props, name, label ) {
		return el( components.ToggleControl, {
			key: name,
			label,
			checked: !! props.attributes[ name ],
			onChange( value ) {
				props.setAttributes( { [ name ]: value } );
			},
		} );
	}

	function column( props, name ) {
		const chosen = props.attributes.columns.split( ',' );
		return el( components.CheckboxControl, {
			key: name,
			label: COLUMNS[ name ],
			checked: chosen.includes( name ),
			onChange( on ) {
				const next = ORDER.filter( ( item ) =>
					item === name ? on : chosen.includes( item )
				);
				props.setAttributes( { columns: next.join( ',' ) } );
			},
		} );
	}

	function controls( props ) {
		return [
			text(
				props,
				'categories',
				__( 'Categories', 'performant-document-library' )
			),
			text(
				props,
				'types',
				__( 'Document types', 'performant-document-library' )
			),
			...ORDER.map( ( name ) => column( props, name ) ),
			el( components.RangeControl, {
				key: 'per_page',
				label: __(
					'Documents per page',
					'performant-document-library'
				),
				min: 10,
				max: 100,
				value: props.attributes.per_page,
				onChange( value ) {
					props.setAttributes( { per_page: value } );
				},
			} ),
			el( components.SelectControl, {
				key: 'orderby',
				label: __( 'Sort by', 'performant-document-library' ),
				value: props.attributes.orderby,
				options: SORTS,
				onChange( value ) {
					props.setAttributes( { orderby: value } );
				},
			} ),
			toggle(
				props,
				'search',
				__( 'Show the search field', 'performant-document-library' )
			),
			toggle(
				props,
				'filters',
				__(
					'Show the category and type filters',
					'performant-document-library'
				)
			),
			toggle(
				props,
				'open_in_browser',
				__(
					'Open PDFs and images in the browser',
					'performant-document-library'
				)
			),
			toggle(
				props,
				'per_page_choice',
				__(
					'Visitors choose how many per page',
					'performant-document-library'
				)
			),
		];
	}

	function edit( props ) {
		return el(
			'div',
			wp.blockEditor.useBlockProps(),
			el(
				wp.blockEditor.InspectorControls,
				null,
				el(
					components.PanelBody,
					{ title: __( 'Library', 'performant-document-library' ) },
					controls( props )
				)
			),
			el( wp.serverSideRender, {
				block: 'performant/document-library',
				attributes: props.attributes,
			} )
		);
	}

	wp.blocks.registerBlockType( 'performant/document-library', {
		apiVersion: 3,
		title: 'Document Library',
		category: 'widgets',
		edit,
		save() {
			return null;
		},
	} );
} )( window.wp );
