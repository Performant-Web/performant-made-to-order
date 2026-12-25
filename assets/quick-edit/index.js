( function () {
	var inline = window.inlineEditPost;
	if ( ! inline ) {
		return;
	}
	var original = inline.edit;
	inline.edit = function ( link ) {
		original.apply( this, arguments );
		var id = typeof link === 'object' ? inline.getId( link ) : link;
		var data = document.getElementById( 'perfmto_inline_' + id );
		var row = document.getElementById( 'edit-' + id );
		if ( ! data || ! row ) {
			return;
		}
		[ 'mode', 'from', 'to', 'when' ].forEach( function ( key ) {
			var field = row.querySelector( '[name="perfmto_' + key + '"]' );
			if ( field ) {
				field.value = data.getAttribute( 'data-' + key ) || '';
			}
		} );
	};
} )();
