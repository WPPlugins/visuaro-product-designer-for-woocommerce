( function ( blocks, element, blockEditor, components, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	blocks.registerBlockType( 'visuaro/designer', {
		edit: function ( props ) {
			var inspector = el( blockEditor.InspectorControls, {},
				el( components.PanelBody, { title: __( 'Product', 'visuaro-product-designer-for-woocommerce' ) },
					el( components.TextControl, {
						label: __( 'Product ID', 'visuaro-product-designer-for-woocommerce' ),
						type: 'number',
						value: props.attributes.productId,
						onChange: function ( v ) { props.setAttributes( { productId: parseInt( v, 10 ) || 0 } ); }
					} ),
					el( components.TextControl, {
						label: __( 'Button label', 'visuaro-product-designer-for-woocommerce' ),
						value: props.attributes.label,
						onChange: function ( v ) { props.setAttributes( { label: v } ); }
					} )
				)
			);
			return el( element.Fragment, {}, inspector,
				el( 'div', blockEditor.useBlockProps( { style: { padding: '24px', border: '1px dashed #999', textAlign: 'center' } } ),
					__( 'Visuaro product designer', 'visuaro-product-designer-for-woocommerce' ) + ' (#' + props.attributes.productId + ')'
				)
			);
		},
		save: function () { return null; }
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
