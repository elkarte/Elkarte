/*!
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 */

/**
 * Initialize the inline attachments posting interface
 *
 * Done as Immediately-Invoked Function Expression, IIFE
 */
(function (){
	let ElkInlineAttachments = (function (selector, editor, opt)
	{
		'use strict';

		opt = $.extend({
			inlineSelector: '.inline_insert',
			data: 'attachid',
			addAfter: 'label',
			template: ''
		}, opt);

		let listAttachs = [],
			init = function (opt) {},
			isImageAttachment = function ($before)
			{
				let name = $before.closest('.statusbar').find('.info').text() || '',
					match = /\.([a-z0-9]+)(?:\s*\([^)]*\))?\s*$/i.exec(name.trim());

				// Without a usable name, assume an image as before
				if (match === null)
				{
					return true;
				}

				return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'tif', 'tiff', 'psd'].indexOf(match[1].toLowerCase()) !== -1;
			},
			selectCustomSize = function ($over)
			{
				$over.find("input[data-size='cust']").prop('checked', true);
				$over.find('.customsize').slideDown();
			},
			addInterface = function ($before, attachId)
			{
				let $trigger,
					$container = $('<div class="ila_container" />'),
					isImage = isImageAttachment($before),
					$over;

				if (typeof opt.trigger !== 'undefined')
				{
					$trigger = opt.trigger.clone();
				}
				else
				{
					$trigger = $('<a />');

					if (typeof opt.triggerClass !== 'undefined')
					{
						$trigger.addClass(opt.triggerClass);
					}
				}

				$container.append($trigger);
				$trigger.on('click', function (e)
				{
					e.preventDefault();

					if (typeof $over !== 'undefined')
					{
						$(document).trigger('click.ila_insert');
						return;
					}

					$over = $(opt.template).hide();
					let firstLi = false,
						$tabs = $over.find("ul[data-group='tabs'] li");
					/*
					 * Behaviours (onSomething)
					 */
					$tabs.each(function (k, v)
					{
						$(this).on('click', function (e)
						{
							e.preventDefault();
							e.stopPropagation();

							$tabs.each(function (k, v)
							{
								$(this).removeClass('active');
							});
							let toShow = $(this).data('tab');
							$(this).addClass('active');
							$over.find('.container').each(function (k, v)
							{
								if ($(this).data('visual') === toShow)
								{
									$(this).show();
								}
								else
								{
									$(this).hide();
								}
							});
						});
						if (firstLi === false)
						{
							$(this).trigger('click');
							firstLi = true;
						}
					});
					$over.find("input[data-size='thumb']").on('change', function (e)
					{
						$over.find('.customsize').slideUp();
					});
					$over.find("input[data-size='full']").on('change', function (e)
					{
						$over.find('.customsize').slideUp();
					});
					$over.find("input[data-size='cust']").on('change', function (e)
					{
						$over.find('.customsize').slideDown();
					});
					// Moving the slider selects the custom size option and mirrors the value in the input box
					$over.find(".range").on('input change', function ()
					{
						$over.find(".visualizesize").val($(this).val());
						selectCustomSize($over);
					});
					// Typing a value selects the custom size option and moves the slider
					$over.find(".visualizesize").on('input', function ()
					{
						let val = parseInt($(this).val(), 10),
							$range = $over.find(".range");

						if (!isNaN(val))
						{
							$range.val(Math.min(Math.max(val, parseInt($range.attr('min'), 10)), parseInt($range.attr('max'), 10)));
						}
						selectCustomSize($over);
					}).on('change', function ()
					{
						// Normalize to the allowed range when leaving the field
						let $range = $over.find(".range"),
							min = parseInt($range.attr('min'), 10),
							max = parseInt($range.attr('max'), 10),
							val = parseInt($(this).val(), 10);

						if (isNaN(val))
						{
							val = parseInt($range.val(), 10);
						}
						val = Math.min(Math.max(val, min), max);
						$(this).val(val);
						$range.val(val);
					});

					$over.find('.button').on('click', function ()
					{
						let ila_text = '[attach';
						if (!isImage && $over.find("input[data-size='link']").is(':checked'))
						{
							$editor_data[editor].insertText('[attachurl]' + attachId + '[/attachurl]', false, true);
							$(document).trigger('click.ila_insert');
							return;
						}

						if (!isImage)
						{
							// Mime thumbnail, no sizing options apply
						}
						else if ($over.find("input[data-size='thumb']").is(':checked'))
						{
							ila_text = ila_text + ' type=thumb';
						}
						else if ($over.find("input[data-size='cust']").is(':checked'))
						{
							let w = parseInt($over.find('.visualizesize').val(), 10);
							if (isNaN(w))
							{
								w = parseInt($over.find('.range').val(), 10);
							}
							// Doesn't really matter that much, but just to ensure it's not 1
							if (w > 10)
							{
								ila_text = ila_text + ' width=' + w;
							}
						}
						else if ($over.find("input[data-size='full']").is(':checked'))
						{
							ila_text = ila_text + ' type=image';
						}

						$over.find(".container[data-visual='align'] input").each(function (k, v)
						{
							if ($(this).is(':checked'))
							{
								if ($(this).data('align') !== 'none')
								{
									ila_text = ila_text + ' align=' + $(this).data('align');

								}
							}
						});

						ila_text = ila_text + ']' + attachId + '[/attach]';
						$editor_data[editor].insertText(ila_text, false, true);
						$(document).trigger('click.ila_insert');
					});
					// Prevents removing the element to disappear when clicking on
					// anything because of the click.ila_insert event
					$over.find('*').on('click', function (e)
					{
						e.stopPropagation();
					});

					/*
					 * Initialization
					 */
					// Default to thumbnail size, no alignment, and a hidden custom size control
					$over.find(".visualizesize").val($over.find(".range").val());
					$over.find(".customsize").hide();
					$over.find("input[data-size='thumb']").prop('checked', true);
					
					// Full / custom sizes make no sense for non images, they get the thumbnail or a link
					if (isImage)
					{
						$over.find('.ila_fileonly').remove();
					}
					else
					{
						$over.find('.ila_imageonly').remove();
					}
					$over.find("input[data-align='none']").prop('checked', true);

					$container.append($over);
					$over.fadeIn(function ()
					{
						$(document).on('click.ila_insert', function ()
						{
							$over.fadeOut(function ()
							{
								$over.remove();
								$over = undefined;
							});
							$(document).off('click.ila_insert');
						});
					});
				}).attr('id', 'inline_attach_' + attachId)
					.data('attachid', attachId);

				$before.after($container);
				listAttachs.push($trigger);
			},
			removeAttach = function (attachId)
			{
				let tmpList = [],
					i;

				for (i = 0; i < listAttachs.length; i++)
				{
					if (listAttachs[i].data('attachid') === attachId)
					{
						break;
					}

					tmpList.push(listAttachs[i]);
				}

				i++;
				for (; i < listAttachs.length; i++)
				{
					tmpList.push(listAttachs[i]);
				}

				listAttachs = tmpList;
				$('#inline_attach_' + attachId).remove();
			};

		init(opt);
		return {
			addInterface: addInterface,
			removeAttach: removeAttach
		};
	});

	// AMD / RequireJS
	if (typeof define !== 'undefined' && define.amd)
	{
		define([], function ()
		{
			return ElkInlineAttachments;
		});
	}
	// CommonJS
	else if (typeof module !== 'undefined' && module.exports)
	{
		module.exports = ElkInlineAttachments;
	}
	// included directly via <script> tag
	else
	{
		this.ElkInlineAttachments = ElkInlineAttachments;
	}
})();
