<?php
/**
 * LetterRip email document.
 *
 * @package LetterRip
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
<style>
@media only screen and (max-width:480px) {
	.rn-inset { padding-left:22px !important; padding-right:22px !important; }
	.rn-title { font-size:34px !important; }
	.rn-body .alignleft,.rn-body .alignright { float:none !important; display:block !important; margin:0 auto 16px !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:<?php echo esc_attr( $canvas ); ?>;color:<?php echo esc_attr( $ink ); ?>;font-family:<?php echo esc_attr( $font ); ?>;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="<?php echo esc_attr( $canvas ); ?>">
<tr><td align="center" style="padding:24px 10px;">
<!--[if mso]><table role="presentation" width="640" align="center"><tr><td><![endif]-->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="<?php echo esc_attr( $paper ); ?>" style="max-width:640px;table-layout:fixed;">
<?php echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Email HTML assembled and sanitized by the sender and renderer. ?>
<tr><td class="rn-inset rn-body" style="padding:26px 36px 32px;color:<?php echo esc_attr( $ink ); ?>;font-family:<?php echo esc_attr( $font ); ?>;font-size:16px;line-height:1.65;overflow-wrap:break-word;">
<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Email HTML assembled and sanitized by the sender and renderer. ?>
<?php echo $pixel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Email HTML assembled and sanitized by the sender and renderer. ?>
</td></tr>
<tr><td class="rn-inset rn-email-footer" bgcolor="<?php echo esc_attr( $footer_bg ); ?>" style="padding:20px 36px 24px;border-top:1px solid <?php echo esc_attr( $canvas ); ?>;color:<?php echo esc_attr( $ink ); ?>;font-family:<?php echo esc_attr( $font ); ?>;font-size:13px;line-height:1.55;overflow-wrap:break-word;">
<?php echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Email HTML assembled and sanitized by the sender and renderer. ?>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
