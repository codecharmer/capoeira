/**
 * "Elegir o subir video" on the video edit screen: pick a file from the media library and put its
 * address in the URL field.
 */
( function () {
	const button = document.getElementById( 'pura_video_pick' );
	const input = document.getElementById( 'pura_video_url' );
	if ( ! button || ! input || ! window.wp?.media ) {
		return;
	}

	let frame = null;
	button.addEventListener( 'click', () => {
		if ( ! frame ) {
			frame = window.wp.media( {
				title: window.puraVideoPicker.title,
				button: { text: window.puraVideoPicker.button },
				library: { type: 'video' },
				multiple: false,
			} );
			frame.on( 'select', () => {
				input.value = frame.state().get( 'selection' ).first().get( 'url' );
			} );
		}
		frame.open();
	} );
} )();
