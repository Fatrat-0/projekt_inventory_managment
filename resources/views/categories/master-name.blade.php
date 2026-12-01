<span class="font-semibold text-gray-900">{{ $category->category_name }}</span>
<p class="mt-1 break-words text-xs text-gray-500">{{ $category->parent_id ? $tree->path($category->category_id).' · #'.$category->category_id : 'Főkategória · #'.$category->category_id }}</p>
