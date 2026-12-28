/* global wp, jQuery, forwpSocialMetabox */
( function ( $ ) {
	'use strict';

	var i18n = ( window.forwpSocialMetabox || {} ).i18n || {};
	var tt = ( window.forwpSocialMetabox || {} ).tiktok || {};
	var TIKTOK = 'tiktok.com';

	// TikTok panel (Content Sharing Guidelines): shown while TikTok is ticked.
	function tiktokChecked( $box ) {
		return $box.find( 'input[name="forwp_social_platforms[]"][value="' + TIKTOK + '"]' ).is( ':checked' );
	}

	function tiktokField( $box, name ) {
		return $box.find( '.forwp-social-tiktok [data-tiktok="' + name + '"]' );
	}

	function tiktokSource( $box ) {
		return $box.data( 'source' ) || $box.find( 'input[name=forwp_social_source]:checked' ).val() || 'post';
	}

	function tiktokLoad( $box ) {
		var $panel = $box.find( '.forwp-social-tiktok' );
		var $msg = $panel.find( '.forwp-social-tiktok__msg' ).text( tt.loading );
		$panel.data( 'creator', null );
		wp.apiFetch( {
			path: '/forwp-social/v1/tiktok/creator?post_id=' + postId( $panel ) +
				'&source=' + encodeURIComponent( tiktokSource( $box ) ) +
				'&video_id=' + ( parseInt( $box.find( '[data-field="video_id"]' ).val(), 10 ) || 0 ),
		} ).then( function ( info ) {
			$panel.data( 'creator', info );
			$msg.text( '' );
			var name = info.nickname || info.username;
			$panel.find( '.forwp-social-tiktok__name' ).text( info.username ? name + ' (@' + info.username + ')' : name );
			if ( info.avatar ) {
				$panel.find( '.forwp-social-tiktok__avatar' ).attr( 'src', info.avatar ).prop( 'hidden', false );
			}

			var $select = tiktokField( $box, 'privacy_level' );
			$select.find( 'option:not([value=""])' ).remove();
			( info.privacy_options || [] ).forEach( function ( level ) {
				$select.append( $( '<option/>' ).val( level ).text( ( tt.privacy || {} )[ level ] || level ) );
			} );
			$select.val( '' );

			[ 'comment', 'duet', 'stitch' ].forEach( function ( key ) {
				var off = !! info[ key + '_disabled' ];
				tiktokField( $box, 'allow_' + key ).prop( 'checked', false ).prop( 'disabled', off )
					.closest( 'label' ).toggleClass( 'is-disabled', off ).attr( 'title', off ? tt.disabledHint : '' );
			} );

			var $title = tiktokField( $box, 'title' );
			if ( ! $title.val() ) {
				$title.val( info.caption || '' );
			}

			var $video = $panel.find( '.forwp-social-tiktok__preview' );
			if ( info.video_url ) {
				$video.attr( 'src', info.video_url ).prop( 'hidden', false );
			} else {
				$video.prop( 'hidden', true ).removeAttr( 'src' );
				$msg.text( tt.noVideo );
			}
			if ( info.max_duration && info.duration > info.max_duration ) {
				$msg.text( String( tt.tooLong ).replace( '%d', info.max_duration ) );
			}
			tiktokSync( $box );
		} ).catch( function ( err ) {
			$msg.text( ( err && err.message ) || i18n.failed );
		} );
	}

	function tiktokChoice( $box ) {
		var choice = { consent: 1 };
		[ 'title', 'privacy_level' ].forEach( function ( name ) {
			choice[ name ] = tiktokField( $box, name ).val();
		} );
		[ 'allow_comment', 'allow_duet', 'allow_stitch', 'commercial', 'brand_organic', 'brand_content' ].forEach( function ( name ) {
			choice[ name ] = tiktokField( $box, name ).is( ':checked' ) ? 1 : 0;
		} );
		return choice;
	}

	function tiktokProblem( $box ) {
		var info = $box.find( '.forwp-social-tiktok' ).data( 'creator' );
		var choice = tiktokChoice( $box );
		if ( ! info ) {
			return tt.loading;
		}
		if ( info.max_duration && info.duration > info.max_duration ) {
			return String( tt.tooLong ).replace( '%d', info.max_duration );
		}
		if ( ! choice.privacy_level ) {
			return tt.needPrivacy;
		}
		if ( choice.commercial && ! choice.brand_organic && ! choice.brand_content ) {
			return tt.needBrand;
		}
		if ( choice.commercial && choice.brand_content && 'SELF_ONLY' === choice.privacy_level ) {
			return tt.privateBrand;
		}
		return '';
	}

	function tiktokLink( text, url ) {
		return $( '<a/>' ).attr( { href: url, target: '_blank', rel: 'noopener' } ).text( text ).prop( 'outerHTML' );
	}

	// Disclosure, branded-content privacy rule, label note, consent text, publish button.
	function tiktokSync( $box ) {
		var $panel = $box.find( '.forwp-social-tiktok' );
		var choice = tiktokChoice( $box );
		var branded = !! ( choice.commercial && choice.brand_content );

		$panel.find( '.forwp-social-tiktok__brand' ).prop( 'hidden', ! choice.commercial );

		var $private = tiktokField( $box, 'privacy_level' ).find( 'option[value="SELF_ONLY"]' );
		$private.prop( 'disabled', branded ).attr( 'title', branded ? tt.privateBrand : '' );
		if ( branded && 'SELF_ONLY' === choice.privacy_level ) {
			tiktokField( $box, 'privacy_level' ).val( '' );
		}

		var label = '';
		if ( branded ) {
			label = tt.labelPaid;
		} else if ( choice.commercial && choice.brand_organic ) {
			label = tt.labelOrganic;
		}
		$panel.find( '.forwp-social-tiktok__label' ).text( label );

		var music = tiktokLink( tt.music, tt.musicUrl );
		var consent = branded ?
			String( tt.consentBrand ).replace( '%1$s', tiktokLink( tt.bcPolicy, tt.bcPolicyUrl ) ).replace( '%2$s', music ) :
			String( tt.consent ).replace( '%s', music );
		$panel.find( '.forwp-social-tiktok__consent' ).html( consent );

		syncButton( $box );
	}

	$( document ).on( 'change', 'input[name="forwp_social_platforms[]"][value="' + TIKTOK + '"], input[name=forwp_social_source]', function () {
		var $box = $( this ).closest( '.forwp-social-box' );
		var on = tiktokChecked( $box );
		$box.find( '.forwp-social-tiktok' ).prop( 'hidden', ! on );
		if ( on ) {
			tiktokLoad( $box );
		} else {
			syncButton( $box );
		}
	} );

	$( document ).on( 'change input', '.forwp-social-tiktok [data-tiktok]', function () {
		tiktokSync( $( this ).closest( '.forwp-social-box' ) );
	} );

	$( document ).on( 'click', '.forwp-social-pick', function ( e ) {
		e.preventDefault();
		var $row = $( this ).closest( '.forwp-social-file' );
		var library = $( this ).data( 'library' );
		var frame = wp.media( {
			title: i18n.choose,
			multiple: false,
			library: library ? { type: library } : {},
		} );
		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			$row.find( 'input[type=hidden]' ).val( file.id );
			$row.find( '.forwp-social-file-name' ).text( file.filename || file.title );
		} );
		frame.open();
	} );

	$( document ).on( 'click', '.forwp-social-clear', function ( e ) {
		e.preventDefault();
		var $row = $( this ).closest( '.forwp-social-file' );
		$row.find( 'input[type=hidden]' ).val( '0' );
		$row.find( '.forwp-social-file-name' ).text( '—' );
	} );

	// Link to a video already on YouTube: search by title, pick, or type the ID.
	function postId( $el ) {
		return parseInt( $el.closest( '.forwp-social-box' ).data( 'post-id' ), 10 );
	}

	function linkVideo( $wrap, video ) {
		var $msg = $wrap.find( '.forwp-social-link-msg' ).text( '…' );
		wp.apiFetch( {
			path: '/forwp-social/v1/link',
			method: 'POST',
			data: { post_id: postId( $wrap ), video: video },
		} ).then( function ( row ) {
			$wrap.html( $( '<a target="_blank" rel="noopener"/>' ).attr( 'href', row.url ).text( i18n.linked + ' ' + row.id ) );
			markDone( $wrap.closest( '.forwp-social-row' ), row.url );
		} ).catch( function ( err ) {
			$msg.text( ( err && err.message ) || i18n.failed );
		} );
	}

	$( document ).on( 'click', '.forwp-social-find', function ( e ) {
		e.preventDefault();
		var $wrap = $( this ).closest( '.forwp-social-link' );
		var $list = $wrap.find( '.forwp-social-found' ).text( '…' );
		wp.apiFetch( { path: '/forwp-social/v1/link/search?post_id=' + postId( $wrap ) } ).then( function ( rows ) {
			$list.empty();
			if ( ! rows.length ) {
				$list.text( i18n.notFound );
				return;
			}
			rows.forEach( function ( row ) {
				$( '<button type="button" class="button-link forwp-social-pick-video"/>' )
					.attr( 'data-id', row.id )
					.text( row.title + ' · ' + ( row.published_at || '' ).slice( 0, 10 ) )
					.appendTo( $( '<div/>' ).appendTo( $list ) );
			} );
		} ).catch( function ( err ) {
			$list.text( ( err && err.message ) || i18n.failed );
		} );
	} );

	$( document ).on( 'click', '.forwp-social-pick-video', function ( e ) {
		e.preventDefault();
		linkVideo( $( this ).closest( '.forwp-social-link' ), $( this ).data( 'id' ) );
	} );

	$( document ).on( 'click', '.forwp-social-link-save', function ( e ) {
		e.preventDefault();
		var $wrap = $( this ).closest( '.forwp-social-link' );
		linkVideo( $wrap, $wrap.find( '.forwp-social-link-input' ).val() );
	} );

	$( document ).on( 'click', '.forwp-social-unlink', function ( e ) {
		e.preventDefault();
		var $wrap = $( this ).closest( '.forwp-social-link' );
		wp.apiFetch( {
			path: '/forwp-social/v1/link?post_id=' + postId( $wrap ) + '&platform=' + encodeURIComponent( String( $wrap.data( 'platform' ) ) ),
			method: 'DELETE',
		} ).then( function () {
			$wrap.text( i18n.unlinked );
			$wrap.closest( '.forwp-social-row' ).find( '.forwp-social-again' ).prop( 'hidden', true );
		} ).catch( function ( err ) {
			$wrap.find( '.forwp-social-link-msg' ).text( ( err && err.message ) || i18n.failed );
		} );
	} );

	// Own date per platform: sent with the button; a queued job moves at once.
	function schedule( $box ) {
		var out = {};
		checkedRows( $box ).each( function () {
			var value = $( this ).find( '.forwp-social-when' ).val();
			if ( value ) {
				out[ String( $( this ).data( 'platform' ) ) ] = value;
			}
		} );
		return out;
	}

	function checkedRows( $box ) {
		return $box.find( '.forwp-social-row' ).has( 'input[name="forwp_social_platforms[]"]:checked' );
	}

	// One row = one platform: its state never blocks the others.
	function rowStatus( $row ) {
		return $row.find( '.forwp-social-status' ).attr( 'data-status' ) || '';
	}

	function isActive( status ) {
		return 'queued' === status || 'processing' === status;
	}

	function setStatus( $row, status, url, title ) {
		var label = ( i18n.statuses || {} )[ status ] || status;
		var $status = $row.find( '.forwp-social-status' ).attr( { 'data-status': status, title: title || '' } ).empty();
		if ( 'published' === status && url ) {
			$status.append( $( '<a target="_blank" rel="noopener"/>' ).attr( 'href', url ).text( label ) );
		} else {
			$status.text( label );
		}
		if ( 'published' === status ) {
			$row.attr( 'data-done', '1' );
		}
		syncRow( $row );
	}

	function syncRow( $row ) {
		var status = rowStatus( $row );
		var active = isActive( status );
		var done = '1' === $row.attr( 'data-done' );
		var $again = $row.find( '.forwp-social-again' );
		if ( active ) {
			$again.attr( 'aria-pressed', 'false' );
		}
		var again = 'true' === $again.attr( 'aria-pressed' );
		// The package has nothing for this platform; media chosen in the box may still go there.
		var blocked = '1' === $row.attr( 'data-blocked' ) && 'package' === tiktokSource( $row.closest( '.forwp-social-box' ) );
		var off = '1' !== $row.attr( 'data-usable' ) || blocked || active || ( done && ! again );
		var $check = $row.find( 'input[name="forwp_social_platforms[]"]' ).prop( 'disabled', off );
		$again.prop( 'hidden', ! done || active || blocked );
		$row.find( '.forwp-social-note' ).prop( 'hidden', ! blocked || done || active );
		$row.find( '.forwp-social-when' ).prop( 'hidden', 'processing' === status || ( blocked && ! active ) || ( done && ! active && ! again ) );
		$row.find( '.forwp-social-link details' ).prop( 'hidden', done );
		if ( off && $check.is( ':checked' ) ) {
			$check.prop( 'checked', false ).trigger( 'change' );
		}
	}

	function markDone( $row, url ) {
		$row.find( '.forwp-social-when' ).attr( 'data-job-id', '' ).val( '' );
		setStatus( $row, 'published', url );
		syncButton( $row.closest( '.forwp-social-box' ) );
	}

	// "Publish again" / "Update the article": opens the row of a published platform, the button sends it.
	$( document ).on( 'click', '.forwp-social-again', function ( e ) {
		e.preventDefault();
		var $row = $( this ).closest( '.forwp-social-row' );
		var on = 'true' !== $( this ).attr( 'aria-pressed' );
		$( this ).attr( 'aria-pressed', on ? 'true' : 'false' );
		$row.find( '.forwp-social-when' ).attr( 'data-job-id', '' ).val( '' );
		syncRow( $row );
		if ( on ) {
			$row.find( 'input[name="forwp_social_platforms[]"]' ).prop( 'checked', true ).trigger( 'change' );
		}
	} );

	function dateMsg( $el, text ) {
		$el.closest( '.forwp-social-box, .forwp-social-manual-box' ).find( '.forwp-social-result, .forwp-social-manual-msg' ).first().text( text );
	}

	$( document ).on( 'change', '.forwp-social-when', function () {
		var $input = $( this );
		var jobId = parseInt( $input.attr( 'data-job-id' ), 10 );
		if ( ! jobId ) {
			var $box = $input.closest( '.forwp-social-box' );
			var $check = $input.closest( '.forwp-social-row' ).find( 'input[name="forwp_social_platforms[]"]' );
			if ( this.value && ! $check.is( ':checked' ) ) {
				$check.prop( 'checked', true ).trigger( 'change' );
			}
			syncButton( $box );
			return;
		}
		if ( ! this.value ) {
			return;
		}
		wp.apiFetch( {
			path: '/forwp-social/v1/jobs/' + jobId + '/schedule',
			method: 'POST',
			data: { run_at: this.value },
		} ).then( function () {
			dateMsg( $input, i18n.dateSaved );
		} ).catch( function ( err ) {
			dateMsg( $input, ( err && err.message ) || i18n.failed );
		} );
	} );

	$( document ).on( 'change', '.forwp-social-plan-when', function () {
		var $input = $( this );
		var $box = $input.closest( '.forwp-social-manual-box' );
		wp.apiFetch( {
			path: '/forwp-social/v1/plan',
			method: 'POST',
			data: {
				post_id: parseInt( $box.data( 'post-id' ), 10 ),
				platform: String( $input.closest( '[data-platform]' ).data( 'platform' ) ),
				run_at: this.value,
			},
		} ).then( function () {
			dateMsg( $input, i18n.dateSaved );
		} ).catch( function ( err ) {
			dateMsg( $input, ( err && err.message ) || i18n.failed );
		} );
	} );

	// Already on another platform: the post link marks it published (and drops a queued job).
	$( document ).on( 'click', '.forwp-social-link-url-save', function ( e ) {
		e.preventDefault();
		var $wrap = $( this ).closest( '.forwp-social-link' );
		var $msg = $wrap.find( '.forwp-social-link-msg' ).text( '…' );
		wp.apiFetch( {
			path: '/forwp-social/v1/crosspost/published',
			method: 'POST',
			data: {
				post_id: postId( $wrap ),
				platform: String( $wrap.data( 'platform' ) ),
				url: $wrap.find( '.forwp-social-link-url' ).val(),
				via: 'manual',
			},
		} ).then( function ( res ) {
			markDone( $wrap.closest( '.forwp-social-row' ), res.url );
			$wrap.html( $( '<a target="_blank" rel="noopener"/>' ).attr( 'href', res.url ).text( i18n.linked + ' ' + res.url ) );
		} ).catch( function ( err ) {
			$msg.text( ( err && err.message ) || i18n.failed );
		} );
	} );

	$( document ).on( 'change', 'input[name=forwp_social_source]', function () {
		var $box = $( this ).closest( '.forwp-social-box' );
		$box.find( '.forwp-social-manual' ).prop( 'hidden', 'package' === this.value );
		$box.find( '.forwp-social-row' ).each( function () {
			syncRow( $( this ) );
		} );
		syncButton( $box );
	} );

	$( document ).on( 'click', '.forwp-social-publish', function ( e ) {
		e.preventDefault();
		var $box = $( this ).closest( '.forwp-social-box' );
		var $out = $box.find( '.forwp-social-result' ).empty();
		var platforms = $box.find( 'input[name="forwp_social_platforms[]"]:checked' ).map( function () {
			return this.value;
		} ).get();

		if ( ! platforms.length ) {
			$out.text( i18n.pick );
			return;
		}

		var options = {};
		$box.find( '[data-field]' ).each( function () {
			options[ $( this ).data( 'field' ) ] = $( this ).val();
		} );

		if ( tiktokChecked( $box ) ) {
			var problem = tiktokProblem( $box );
			if ( problem ) {
				$out.text( problem );
				return;
			}
			options.tiktok = tiktokChoice( $box );
		}

		var $button = $( this );
		$box.data( 'sending', true );
		syncButton( $box );
		$button.text( i18n.working );

		wp.apiFetch( {
			path: '/forwp-social/v1/jobs',
			method: 'POST',
			data: {
				post_id: parseInt( $box.data( 'post-id' ), 10 ),
				platforms: platforms,
				source: $box.data( 'source' ) || $box.find( 'input[name=forwp_social_source]:checked' ).val() || 'post',
				options: options,
				again: checkedRows( $box ).has( '.forwp-social-again[aria-pressed="true"]' ).map( function () {
					return String( $( this ).data( 'platform' ) );
				} ).get(),
				schedule: schedule( $box ),
			},
		} ).then( function ( report ) {
			var reasons = i18n.reasons || {};
			$box.data( 'sending', false );
			Object.keys( report ).forEach( function ( key ) {
				var result = report[ key ];
				var $row = $box.find( '.forwp-social-row[data-platform="' + key + '"]' );
				var name = $row.find( 'label > span' ).last().text() || key;
				if ( result.job_id ) {
					$row.find( '.forwp-social-when' ).attr( 'data-job-id', result.job_id ).val( result.run_at_local || '' );
					setStatus( $row, 'queued' );
					$( '<div/>' ).text( name + ': ' + i18n.queued ).appendTo( $out );
				} else {
					$( '<div/>' ).text( name + ': ' + i18n.skipped + ', ' + ( reasons[ result.skipped ] || result.skipped ) ).appendTo( $out );
				}
			} );
			syncButton( $box );
			watchJobs( $box );
		} ).catch( function ( err ) {
			$box.data( 'sending', false );
			$out.text( ( err && err.message ) || i18n.failed );
			syncButton( $box );
		} );
	} );

	// The button speaks only for the ticked platforms; queued and published ones do not lock it.
	function syncButton( $box ) {
		var $button = $box.find( '.forwp-social-publish' );
		if ( ! $button.data( 'label' ) ) {
			$button.data( 'label', $button.text() );
		}
		var $rows = checkedRows( $box );
		var dated = $rows.filter( function () {
			return !! $( this ).find( '.forwp-social-when' ).val();
		} ).length;
		var blocked = !! $box.data( 'sending' ) || ( tiktokChecked( $box ) && !! tiktokProblem( $box ) );
		$button.prop( 'disabled', blocked ).text( $rows.length && dated === $rows.length ? i18n.scheduleBtn : $button.data( 'label' ) );
	}

	function hasActive( $box ) {
		return $box.find( '.forwp-social-row' ).toArray().some( function ( row ) {
			return isActive( rowStatus( $( row ) ) );
		} );
	}

	function watchJobs( $box ) {
		if ( $box.data( 'watching' ) ) {
			return;
		}
		$box.data( 'watching', true );
		var tick = function () {
			wp.apiFetch( { path: '/forwp-social/v1/jobs?post_id=' + parseInt( $box.data( 'post-id' ), 10 ) } ).then( function ( rows ) {
				var seen = {};
				( rows || [] ).forEach( function ( row ) {
					if ( seen[ row.platform ] ) {
						return; // Newest first: keep the latest job per platform.
					}
					seen[ row.platform ] = true;
					var $row = $box.find( '.forwp-social-row[data-platform="' + row.platform + '"]' );
					// Only rows that were waiting: a finished row must not jump back to an older job.
					if ( ! $row.length || ! isActive( rowStatus( $row ) ) || row.status === rowStatus( $row ) ) {
						return;
					}
					if ( ! isActive( row.status ) ) {
						$row.find( '.forwp-social-when' ).attr( 'data-job-id', '' ).val( '' );
					}
					setStatus( $row, row.status, row.remote_url, 'failed' === row.status ? row.message : '' );
				} );
				syncButton( $box );
				if ( hasActive( $box ) ) {
					setTimeout( tick, 15000 );
				} else {
					$box.data( 'watching', false );
				}
			} ).catch( function () {
				setTimeout( tick, 30000 );
			} );
		};
		setTimeout( tick, 15000 );
	}

	$( document ).on( 'change', 'input[name="forwp_social_platforms[]"]', function () {
		syncButton( $( this ).closest( '.forwp-social-box' ) );
	} );

	$( document ).on( 'click', '.forwp-social-mark', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $row = $btn.closest( '[data-platform]' );
		var $box = $btn.closest( '.forwp-social-manual-box' );
		var $msg = $box.find( '.forwp-social-manual-msg' );
		$btn.prop( 'disabled', true );
		wp.apiFetch( {
			path: '/forwp-social/v1/crosspost/published',
			method: 'POST',
			data: {
				post_id: parseInt( $box.data( 'post-id' ), 10 ),
				platform: String( $row.data( 'platform' ) ),
				url: $row.find( '.forwp-social-mark-url' ).val(),
				via: 'manual',
			},
		} ).then( function ( res ) {
			var $link = $( '<a target="_blank" rel="noopener"></a>' ).attr( 'href', res.url ).text( i18n.markedDone );
			$row.find( '.forwp-social-status' ).attr( 'data-status', 'published' ).empty().append( $link );
			$row.find( '.forwp-social-mark-form' ).remove();
			$msg.text( res.sync_error || '' );
		} ).catch( function ( err ) {
			$btn.prop( 'disabled', false );
			$msg.text( ( err && err.message ) || i18n.failed );
		} );
	} );

	// "Cancel" / "Restore" of one manual platform, "Cancel all" outside a row. The box is rebuilt on reload only.
	$( document ).on( 'click', '.forwp-social-cancel', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $box = $btn.closest( '.forwp-social-manual-box' );
		var $row = $btn.closest( '[data-platform]' );
		var restore = '1' === String( $btn.attr( 'data-restore' ) || '' );
		$btn.prop( 'disabled', true );
		wp.apiFetch( {
			path: '/forwp-social/v1/plan/cancel',
			method: 'POST',
			data: {
				post_id: parseInt( $box.data( 'post-id' ), 10 ),
				platform: $row.length ? String( $row.data( 'platform' ) ) : '',
				restore: restore,
			},
		} ).then( function ( index ) {
			$btn.prop( 'disabled', false );
			$box.find( 'li[data-platform]' ).each( function () {
				var $one = $( this );
				var status = ( ( index || {} )[ String( $one.data( 'platform' ) ) ] || {} ).status || '';
				var off = 'cancelled' === status;
				if ( ! status || 'published' === status ) {
					return;
				}
				$one.find( '.forwp-social-status' ).attr( 'data-status', status ).text( ( i18n.statuses || {} )[ status ] || status );
				$one.find( '.forwp-social-plan-when, .forwp-social-mark-form' ).prop( 'hidden', off );
				$one.find( '.forwp-social-cancel' ).attr( 'data-restore', off ? '1' : '' ).text( off ? i18n.restore : i18n.cancel );
			} );
			$box.find( '.forwp-social-manual-msg' ).text( restore ? i18n.restored : i18n.cancelled );
		} ).catch( function ( err ) {
			$btn.prop( 'disabled', false );
			$box.find( '.forwp-social-manual-msg' ).text( ( err && err.message ) || i18n.failed );
		} );
	} );

	$( document ).on( 'click', '.forwp-social-notify', function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var $box = $btn.closest( '.forwp-social-manual-box' );
		var $msg = $box.find( '.forwp-social-manual-msg' );
		$btn.prop( 'disabled', true );
		wp.apiFetch( {
			path: '/forwp-social/v1/crosspost/notify',
			method: 'POST',
			data: { post_id: parseInt( $box.data( 'post-id' ), 10 ) },
		} ).then( function () {
			$btn.prop( 'disabled', false );
			$msg.text( i18n.notifySent );
		} ).catch( function ( err ) {
			$btn.prop( 'disabled', false );
			$msg.text( ( err && err.message ) || i18n.failed );
		} );
	} );

	$( function () {
		$( '.forwp-social-box' ).each( function () {
			syncButton( $( this ) );
			if ( hasActive( $( this ) ) ) {
				watchJobs( $( this ) );
			}
		} );
	} );
} )( jQuery );
