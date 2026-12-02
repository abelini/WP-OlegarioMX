<?php $sidebar = kontrast_sidebar_secondary(); ?>

<div class="sidebar s2">
	
	<a class="sidebar-toggle" title="<?php esc_attr_e('Expand Sidebar','kontrast'); ?>"><i class="fa icon-sidebar-toggle"></i></a>
	
	<div class="sidebar-content">
		
		<?php if(!wp_is_mobile()){ 
		
		
		/*?>
		<div id="alxposts-2" class="widget widget_alx_posts">
			<h3 class="group"><span>El clima en culiacán</span></h3>
			
			<?php $w = the_weather(); ?>
			<div class="clima">
				<p><img src="<?php echo $w['current']['image']?>" alt="<?php echo $w['current']['desc']?>"/> <?php echo $w['current']['temp']?>° C<br/><span><?php echo $w['current']['desc']?></span></p>
			</div>
			<div class="forecast">
				<table>
					<tr>
				<?php foreach($w['forecast'] as $hourlyForecast){ ?>
					<?php $time = new Datetime(); $time->setTimestamp($hourlyForecast->dt); $time->setTimezone(new DateTimeZone('America/Mazatlan'));?>
						<td>
							<p>
								<span class="time"><?php echo $time->format('g:iA')?></span>
								<span class="icon <?php if(isset($hourlyForecast->sun)) echo ' sun';?>"><img src="https://olegario.mx/wp-content/plugins/weather-icons/<?php echo $hourlyForecast->weather[0]->icon ?>.png" alt="<?php echo $hourlyForecast->weather[0]->description ?>"/></span>
								<span class="temp"><?php echo $hourlyForecast->temp ?></span>
							</p>
						</td>
				<?php } ?>
					</tr>
				</table>
			</div>
		</div>
		<?php */} ?>
		<?php /*
		<div id="alxposts-3" class="widget widget_alx_posts">
			<h3 class="group"><span>Edición impresa</span></h3>
			
			<?php $revista = revista();?>
			<h2></h2>
			<a href="https://issuu.com/afondo.mx/docs/<?php echo $revista['name']?>" target="_blank" title="<?php echo ucfirst(strtolower(str_ireplace(['EDICIÓN ', 'edición '], '', $revista['title'])))?>">
				<img src="https://image.issuu.com/<?php echo $revista['documentId']?>/jpg/page_1_thumb_large.jpg" alt="Revista" class=""/>
			</a>
		</div>
		*/ ?>
		<?php if ( get_theme_mod( 'post-nav','s1' ) == 's2') { get_template_part('inc/post-nav'); } ?>
		
		<?php dynamic_sidebar($sidebar); ?>
		
	</div>
</div>