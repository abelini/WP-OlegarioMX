<?php /* Template Name: Revista */ ?>

<?php get_header(); ?>

<div class="content">
	
	<?php get_template_part('inc/page-title'); ?>
	
	<div class="pad group">
		
		<?php while ( have_posts() ): the_post(); ?>
		
			<article <?php post_class('group'); ?>>
				
				<?php get_template_part('inc/page-image'); ?>
				
				<div class="entry themeform">
					<?php the_content(); ?>
					
					<?php
						$endpoint = 'https://api.issuu.com/1_0?';
						$apiKey = 'rvnyotf4eefmgwr709u3w6cc3jvgevlx';
						$secret = 'sin54svmrdrb068kc5230xd0n057kgrb';
						$docId = get_query_var('documentId', null);
						
						if($docId !== null) {
							$documentParams = [
								'action' => 'issuu.document_embed.add',
								'apiKey' => $apiKey,
								'documentId' => $docId,
								'format' => 'json',
								'height' => 720,
								'readerStartPage' => 1,
								'width' => 1280,
							];
							$querystring = http_build_query($documentParams);
							$signature = md5($secret . str_replace(['=', '&'], '', $querystring));
							$request = $endpoint . $querystring .'&signature='. $signature;
							$response = file_get_contents($request);
							
							$embedId = (json_decode($response))->rsp->_content->documentEmbed->id;
							
							$embedParams = [
								'action' => 'issuu.document_embed.get_html_code',
								'apiKey' => $apiKey,
								'embedId' => $embedId,
							];
							$querystring = http_build_query($embedParams);
							$signature = md5($secret . str_replace(['=', '&'], '', $querystring));
							$request = $endpoint . $querystring .'&signature='. $signature;
							$embed = file_get_contents($request);
						} else {
							// error
							$embed = '<p>No se ha proporcionado un <em>documentId</em>, o el <em>documentId</em> no es válido.</p>';
						}
						
						echo $embed;
					?>
					
					<div class="clear"></div>
				</div><!--/.entry-->
				
			</article>
					
		<?php endwhile; ?>
		
	</div><!--/.pad-->
	
</div><!--/.content-->

<style>
	.col-2cr .main-inner{padding-left:0;background:none;}
</style>

<?php get_footer(); ?>

