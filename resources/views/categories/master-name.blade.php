<a href="{{ route('products.index', ['category_id'=>$category->category_id]) }}" class="font-semibold text-indigo-700 hover:underline">{{ $category->category_name }}</a>
<p class="mt-1 break-words text-xs text-gray-500">{{ $category->parent_id ? $tree->path($category->category_id).' · #'.$category->category_id : 'Főkategória · #'.$category->category_id }}</p>
