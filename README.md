# Media

Get a WordPress attachment's picture from its id -- its address at a size, its alt text, its copies and their files --
with an attachment that has gone treated as no picture rather than an error.

## What it does

Everything that keeps a picture keeps an attachment id, and everything that draws one asks core the same few things:
is it still there, what is its address at this size, what does it say for somebody who cannot see it. Written out at
each call site, the answers drift -- one screen checks the id, another prints core's `false` as an empty `src`, another
forgets the alt text. This asks them one way, and a deleted picture, a PDF or an id of 0 is simply no picture.

## Features

* Get a picture's address at a size, or `''` when there is no picture
* Get the picture as an API wants it: id, address, alt text, width and height
* Read the alt text somebody typed in the media library
* Ask whether an id is still a picture before choosing what to draw
* List a picture's copies biggest first, to find the largest one a service will take
* Find the file behind a copy on this disk, and its type, to measure it before sending it

It draws no markup -- `wp_get_attachment_image()` already does, with `srcset` and lazy loading -- and it never fetches
anything: every address comes from core, so an offload plugin's filters are honoured, and a file that is not on this
disk is reported as not here.

## Installation

```bash
composer require sugarcommerce/media
```

## Quick start

```php
use SugarCommerce\Media\Image;

// A product's picture in a list, or the product icon when it has none.
$thumbnail = Image::url( (int) $product->image_id );               // 'thumbnail' unless asked
$avatar    = '' !== $thumbnail ? [ 'image' => $thumbnail ] : [ 'icon' => 'product' ];

// The same picture in an API response, or null.
$image = Image::get( (int) $product->image_id, 'medium' );
// [ 'id' => 42, 'url' => 'https://…-300x200.jpg', 'alt' => 'A yellow field', 'width' => 300, 'height' => 200 ]
```

## The rest

```php
Image::exists( $id );                                   // still a picture in the media library
Image::alt( $id );                                      // as kept; escape it where it is printed
Image::sizes( $id, [ 'thumbnail', 'medium', 'full' ] ); // [ size => [ url, width, height ] ], in the order asked
Image::sizes( $id );                                    // every copy: 'full', then by width, widest first
Image::mime( $id, 'large' );                            // a copy's own type: 'image/webp', say
Image::path( $id, 'large' );                            // its file on this disk, or '' (offloaded, say)
```

"A picture" is an attachment with a file whose type is an image: core's `wp_attachment_is_image()`, after checking that
the post is an attachment at all. Prime the attachments of a list first (`_prime_post_caches( $ids, false, true )`) and
a page of them asks the database twice.

## Security

* Makes no request: every address is core's, every file is looked at on this disk
* Never follows a copy's name out of the uploads folder, so tampered meta cannot point it at another file
* Returns alt text as kept, for the caller to escape where it is printed

## Requirements

* PHP 8.3 or later
* WordPress 7.1 or later

## License

GPL-2.0-or-later
