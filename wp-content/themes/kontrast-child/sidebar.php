<?php 
	$sidebar = kontrast_sidebar_primary();
	$layout = kontrast_layout_class();
	if ( $layout != 'col-1c'):
?>

	<div class="sidebar s1 <?php if ( get_theme_mod( 'light-sidebar', 'off' ) != 'on' ) echo 'dark'; ?>">
		
		<a class="sidebar-toggle" title="<?php esc_attr_e('Expand Sidebar','kontrast'); ?>"><i class="fa icon-sidebar-toggle"></i></a>
		
		<div class="sidebar-content">
			
			<?php if ( get_theme_mod( 'post-nav','s1' ) == 's1') { get_template_part('inc/post-nav'); } ?>
			
			<?php if( is_page_template('page-templates/child-menu.php') ): ?>
			<ul class="child-menu group">
				<?php wp_list_pages('title_li=&sort_column=menu_order&depth=3'); ?>
			</ul>
			<?php endif; ?>
			
			<?php dynamic_sidebar($sidebar); ?>
			
			<?php /*
			<div class="widget">
				<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"></script>
				<!-- WPSidebarSquaredOlegarioMX -->
				<ins class="adsbygoogle" style="display:block" data-ad-client="ca-pub-0637889625903262" data-ad-slot="3183991959" data-ad-format="auto" data-full-width-responsive="true"></ins>
				<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
			</div>
			*/
			?>
		</div><!--/.sidebar-content-->
		
	</div><!--/.sidebar-->

	<?php if ($layout == 'col-3cm' || $layout == 'col-3cl' || $layout == 'col-3cr' ) get_template_part('sidebar-2'); ?>
	
<?php endif; ?>