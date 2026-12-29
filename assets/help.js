/* Offer Links → Help: copy the site details. */
( function () {
	const box = document.getElementById( 'bignall-ol-help-details' );
	const button = document.getElementById( 'bignall-ol-help-copy' );
	const status = document.getElementById( 'bignall-ol-help-copied' );
	if ( ! box || ! button || ! status ) {
		return;
	}
	button.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( box.value );
			status.textContent = window.bignallOlHelp.copied;
		} catch ( e ) {
			// No clipboard access (such as a site without https): leave it selected to copy by hand.
			box.focus();
			box.select();
			status.textContent = window.bignallOlHelp.manual;
		}
	} );
}() );
