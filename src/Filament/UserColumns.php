<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament;

use Filagora\Core\Support\UserModel;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Shows and searches a related user by display name and, when the host's users have one, username.
 */
final class UserColumns
{
    /**
     * @return list<string>
     */
    private static function searchable(): array
    {
        $attributes = [UserModel::titleAttribute()];

        if ($attributes[0] !== 'username' && Schema::hasColumn(UserModel::table(), 'username')) {
            $attributes[] = 'username';
        }

        return $attributes;
    }

    private static function hasUsername(): bool
    {
        return in_array('username', self::searchable(), true);
    }

    public static function column(string $relation, string $label): TextColumn
    {
        $column = TextColumn::make($relation.'.'.UserModel::titleAttribute())
            ->label($label)
            ->placeholder('-')
            ->searchable(self::searchable());

        return self::hasUsername()
            ? $column->description(fn (Model $record): ?string => ($username = data_get($record, $relation.'.username')) !== null && $username !== '' ? '@'.$username : null)
            : $column;
    }

    public static function select(string $name, string $relation, string $label): Select
    {
        $select = Select::make($name)
            ->label($label)
            ->relationship($relation, UserModel::titleAttribute())
            ->searchable(self::searchable())
            ->preload();

        if (self::hasUsername()) {
            $title = UserModel::titleAttribute();

            $select->getOptionLabelFromRecordUsing(fn (Model $record): string => $record->getAttribute($title).' (@'.$record->getAttribute('username').')');
        }

        return $select;
    }
}
